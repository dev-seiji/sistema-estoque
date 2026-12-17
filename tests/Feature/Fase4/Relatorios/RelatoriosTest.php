<?php

use App\Actions\Custody\ReverseFirearmMovementAction;
use App\Exports\CustodyBookExport;
use App\Filament\Pages\Reports;
use App\Models\Firearm;
use App\Models\Owner;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use App\Models\User;
use App\Support\Documents;
use App\Support\Mask;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = osUsuario('admin');
});

/** Linhas do CSV baixado (sem o BOM; separador ; do Excel pt-BR). */
function relCsv(TestResponse $response): array
{
    $response->assertOk();
    $content = $response->streamedContent();
    expect($content)->toStartWith("\u{FEFF}");
    $lines = preg_split('/\r?\n/', trim(ltrim($content, "\u{FEFF}")));

    return array_map(fn ($line) => str_getcsv($line, ';'), $lines);
}

/** Linhas do XLSX baixado, lidas com o reader do openspout; nenhuma célula pode ser fórmula. */
function relXlsx(TestResponse $response): array
{
    $response->assertOk();
    $file = tempnam(sys_get_temp_dir(), 'rel').'.xlsx';
    file_put_contents($file, $response->streamedContent());
    $reader = new XlsxReader;
    $reader->open($file);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCells() as $cell) {
                expect($cell)->not->toBeInstanceOf(FormulaCell::class);
            }
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    unlink($file);

    return $rows;
}

/** Texto dos streams do PDF (FlateDecode descomprimido). */
function relPdfText(string $pdf): string
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);

    return implode("\n", array_map(fn ($s) => @gzuncompress($s) ?: $s, $m[1]));
}

function relUrl(string $report, string $format, array $query = []): string
{
    return route('reports.export', ['report' => $report, 'format' => $format] + $query);
}

describe('relatório 1: armas presentes', function () {
    it('lista só as OS abertas, com os dados completos para staff', function () {
        $presente = osEntrada(Owner::factory()->create(['name' => 'Dono Presente']), $this->admin);
        $entregue = osSaida(osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'OUTRA999']), $this->admin);
        $estornada = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'ESTORNO1']);
        app(ReverseFirearmMovementAction::class)->execute($estornada->movements()->sole(), 'Entrada por engano', $this->admin);

        $rows = relCsv($this->actingAs($this->admin)->get(relUrl('armas-presentes', 'csv')));

        expect($rows)->toHaveCount(2)
            ->and($rows[0])->toBe(['OS', 'Entrada', 'Dias na oficina', 'Dono', 'Arma', 'Série', 'CRAF', 'Guia ou porte'])
            ->and($rows[1][0])->toBe($presente->code)
            ->and($rows[1][3])->toBe('Dono Presente')
            ->and($rows[1][4])->toBe('Pistola TAURUS G2C (9MM)')
            ->and($rows[1][5])->toBe('ABC12345')
            ->and($rows[1][6])->toContain('CRAF778899')
            ->and($rows[1][7])->toContain('GUIA44332211')
            ->and(implode(';', array_merge(...$rows)))->not->toContain($entregue->code)->not->toContain($estornada->code);
    });
});

describe('relatório 2: livro', function () {
    it('um movimento por linha, em ordem, com estorno e motivo, quem retirou e guia de retorno', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00', 'America/Sao_Paulo'));
        $fora = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'FORA0001']);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00', 'America/Sao_Paulo'));
        $os = osEntrada(Owner::factory()->create(['name' => 'Dono Livro']), $this->admin);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 15:30', 'America/Sao_Paulo'));
        $os = osSaida($os, $this->admin);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 08:00', 'America/Sao_Paulo'));
        app(ReverseFirearmMovementAction::class)->execute($os->movements()->latest('id')->first(), 'Saída lançada por engano', $this->admin);

        $rows = relCsv($this->actingAs($this->admin)->get(relUrl('livro', 'csv', ['de' => '2026-12-01', 'ate' => '2026-12-03'])));

        expect($rows)->toHaveCount(4)
            ->and(array_column($rows, 0))->toBe(['Data e hora', '01/12/2026 09:00', '02/12/2026 15:30', '03/12/2026 08:00'])
            ->and(array_column($rows, 1))->toBe(['Tipo', 'Entrada', 'Saída', 'Estorno da saída: Saída lançada por engano'])
            ->and(array_unique(array_column(array_slice($rows, 1), 2)))->toBe([$os->code])
            ->and($rows[1][3])->toBe('Dono Livro')
            ->and($rows[1][4])->toBe(Documents::formatDocument($os->owner_snapshot['document']))
            ->and($rows[1][4])->toMatch('/^\d{3}\.\d{3}\.\d{3}-\d{2}$/')
            ->and($rows[1][7])->toBe('SINARM REG55667788')
            ->and($rows[1][10])->toBe('')
            ->and($rows[2][10])->toBe('Quem Retira, CPF '.Documents::formatDocument($os->owner_snapshot['document']).', RG 99.888.777-6')
            ->and($rows[2][11])->toBe('RET66554433 (validade 01/02/2027)')
            ->and(implode(';', array_merge(...$rows)))->not->toContain($fora->code);
    });

    it('ordena por occurred_at e depois id, não só por id', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00', 'America/Sao_Paulo'));
        $depois = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'DEPOIS01']);
        $antes = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'ANTES001']);
        // Movimento é imutável (trigger): para simular, a hora é gravada antes do id maior.
        DB::statement('ALTER TABLE firearm_movements DISABLE TRIGGER trg_firearm_movements_immutable');
        DB::table('firearm_movements')->where('service_order_id', $antes->id)->update(['occurred_at' => '2026-12-05 11:00:00']);
        DB::statement('ALTER TABLE firearm_movements ENABLE TRIGGER trg_firearm_movements_immutable');

        $rows = relCsv($this->actingAs($this->admin)->get(relUrl('livro', 'csv', ['de' => '2026-12-05', 'ate' => '2026-12-05'])));

        expect(array_column(array_slice($rows, 1), 2))->toBe([$antes->code, $depois->code]);
    });

    it('inclui o último segundo do dia final e exclui o dia seguinte, mesmo com a sessão do banco em UTC', function () {
        $dentro = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'DENTRO01']);
        $fora = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'FORA0001']);
        DB::statement('ALTER TABLE firearm_movements DISABLE TRIGGER trg_firearm_movements_immutable');
        DB::table('firearm_movements')->where('service_order_id', $dentro->id)->update(['occurred_at' => '2026-12-05 23:59:59-03:00']);
        DB::table('firearm_movements')->where('service_order_id', $fora->id)->update(['occurred_at' => '2026-12-06 00:00:00-03:00']);
        DB::statement('ALTER TABLE firearm_movements ENABLE TRIGGER trg_firearm_movements_immutable');
        // occurred_at é timestamptz(0): sem microssegundos. O risco real é o fuso da sessão diferente do app.
        DB::statement("SET LOCAL TIME ZONE 'UTC'");

        $rows = relCsv($this->actingAs($this->admin)->get(relUrl('livro', 'csv', ['de' => '2026-12-05', 'ate' => '2026-12-05'])));

        expect(array_column(array_slice($rows, 1), 2))->toBe([$dentro->code])
            ->and($rows[1][0])->toBe('05/12/2026 23:59');
    });

    it('grava book.printed só com o período, em qualquer formato', function (string $format) {
        $this->actingAs($this->admin)->get(relUrl('livro', $format, ['de' => '2026-12-01', 'ate' => '2026-12-09']))->assertOk();

        $log = DB::table('activity_log')->where('event', 'book.printed')->sole();
        expect(json_decode($log->properties, true))->toBe(['de' => '2026-12-01', 'ate' => '2026-12-09'])
            ->and($log->causer_id)->toBe($this->admin->id);
    })->with(['csv', 'xlsx', 'pdf']);

    it('grava report.exported nos relatórios 1, 3 e 4, sem a série (LGPD)', function () {
        $dono = Owner::factory()->create();
        $this->actingAs($this->admin);
        $this->get(relUrl('armas-presentes', 'csv'))->assertOk();
        $this->get(relUrl('historico-proprietario', 'xlsx', ['owner' => $dono->id]))->assertOk();
        $this->get(relUrl('historico-serie', 'pdf', ['serie' => 'ABC12345']))->assertOk();

        $logs = DB::table('activity_log')->where('event', 'report.exported')->orderBy('id')->get();
        expect($logs->map(fn ($l) => json_decode($l->properties, true))->all())->toEqual([ // jsonb não guarda a ordem das chaves
            ['report' => 'armas-presentes', 'format' => 'csv'],
            ['report' => 'historico-proprietario', 'format' => 'xlsx', 'owner_id' => $dono->id],
            ['report' => 'historico-serie', 'format' => 'pdf'],
        ])->and($logs->pluck('causer_id')->unique()->all())->toBe([$this->admin->id])
            ->and(DB::table('activity_log')->where('properties', 'like', '%ABC12345%')->exists())->toBeFalse();
    });

    it('a view do PDF traz cabeçalho legal, título e as linhas', function () {
        $os = osEntrada(Owner::factory()->create(['name' => 'Dono Na View']), $this->admin);
        $export = new CustodyBookExport(CarbonImmutable::today(), CarbonImmutable::today(), false);

        $html = view('reports.pdf', ['title' => $export->title(), 'headings' => $export->headings(), 'rows' => $export->rows(), 'book' => true])->render();

        expect($html)->toContain('Armeiro responsável')
            ->toContain('Livro de entrada e saída de')
            ->toContain($os->code)->toContain('Dono Na View')->toContain('ABC12345')->toContain('CRAF778899');
    });
});

describe('PDF', function () {
    it('gera PDF para staff', function (string $report, array $query) {
        osEntrada(Owner::factory()->create(), $this->admin);

        $response = $this->actingAs(osUsuario('operator'))->get(relUrl($report, 'pdf', $query))->assertOk();

        expect($response->headers->get('Content-Type'))->toBe('application/pdf')
            ->and(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
    })->with([
        'livro com 31 dias' => ['livro', ['de' => '2026-12-01', 'ate' => '2026-12-31']],
        'armas presentes' => ['armas-presentes', []],
    ]);
});

it('o PDF do livro traz "Página 1 de 1" e a rubrica; o dos outros relatórios, sem rubrica', function () {
    osEntrada(Owner::factory()->create(), $this->admin);

    $livro = relPdfText($this->actingAs($this->admin)->get(relUrl('livro', 'pdf', ['de' => '2026-12-01', 'ate' => '2026-12-09']))->assertOk()->getContent());
    $presentes = relPdfText($this->actingAs($this->admin)->get(relUrl('armas-presentes', 'pdf'))->assertOk()->getContent());

    expect($livro)->toContain('gina 1 de 1')->toContain('Rubrica do armeiro')
        ->and($presentes)->toContain('gina 1 de 1')->not->toContain('Rubrica do armeiro');
});

it('o PDF dos históricos 3 e 4 traz a OS e "Página 1 de 1", sem rubrica', function (string $report) {
    $dono = Owner::factory()->create();
    osEntrada($dono, $this->admin);
    $query = $report === 'historico-proprietario' ? ['owner' => $dono->id] : ['serie' => 'ABC12345'];

    $response = $this->actingAs(osUsuario('operator'))->get(relUrl($report, 'pdf', $query))->assertOk();

    // A coluna estreita quebra o código da OS em duas linhas no PDF; série e serviço saem inteiros.
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(str_starts_with($response->getContent(), '%PDF'))->toBeTrue()
        ->and(relPdfText($response->getContent()))->toContain('ABC12345')->toContain('Limpeza geral')
        ->toContain('gina 1 de 1')->not->toContain('Rubrica do armeiro');
})->with(['historico-proprietario', 'historico-serie']);

describe('livro em PDF: no máximo 31 dias', function () {
    it('recusa 32 dias no PDF com mensagem clara, sem gravar book.printed', function () {
        $this->actingAs($this->admin)->from('/admin/relatorios')
            ->get(relUrl('livro', 'pdf', ['de' => '2026-12-01', 'ate' => '2027-01-01']))
            ->assertRedirect('/admin/relatorios')
            ->assertSessionHasErrors(['ate' => 'O livro em PDF aceita no máximo 31 dias. Para um período maior, baixe em CSV ou XLSX.']);

        expect(DB::table('activity_log')->where('event', 'book.printed')->exists())->toBeFalse();
    });

    it('CSV e XLSX não têm limite de período', function (string $format) {
        $this->actingAs($this->admin)->get(relUrl('livro', $format, ['de' => '2020-01-01', 'ate' => '2030-12-31']))->assertOk();
    })->with(['csv', 'xlsx']);

    it('a página Relatórios mostra o limite', function () {
        $this->actingAs($this->admin);

        Livewire::test(Reports::class)->assertSee('O livro em PDF aceita no máximo 31 dias');
    });
});

describe('injeção de fórmula', function () {
    it('texto que começa com = ou - ganha apóstrofo no CSV e no XLSX', function (string $format) {
        $dono = Owner::factory()->create(['name' => '=1+1']);
        osEntrada($dono, $this->admin, ['serviceRequested' => '- troca de mola']);
        $read = $format === 'csv' ? relCsv(...) : relXlsx(...);

        $rows = $read($this->actingAs($this->admin)->get(relUrl('historico-proprietario', $format, ['owner' => $dono->id])));

        expect($rows[1][4])->toBe("'=1+1")
            ->and($rows[1][11])->toBe("'- troca de mola");
    })->with(['csv', 'xlsx']);
});

describe('históricos incluem arquivados', function () {
    it('histórico por proprietário traz as OS do dono arquivado e só as dele', function () {
        $dono = Owner::factory()->create();
        $os1 = osSaida(osEntrada($dono, $this->admin), $this->admin);
        $os2 = osSaida(osEntrada($dono, $this->admin), $this->admin);
        $outra = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'OUTRA999']);
        $dono->delete();

        $rows = relCsv($this->actingAs($this->admin)->get(relUrl('historico-proprietario', 'csv', ['owner' => $dono->id])));

        expect(array_column(array_slice($rows, 1), 0))->toBe([$os1->code, $os2->code])
            ->and($rows[1][1])->toBe('Entregue')
            ->and($rows[1][11])->toBe('Limpeza geral')
            ->and($rows[1][12])->toBe('Troca de mola')
            ->and(implode(';', array_merge(...$rows)))->not->toContain($outra->code);
    });

    it('histórico por série normaliza a busca e traz fichas arquivadas', function () {
        $os = osSaida(osEntrada(Owner::factory()->create(), $this->admin), $this->admin);
        Firearm::sole()->delete();
        $outra = osEntrada(Owner::factory()->create(), $this->admin, ['serialNumber' => 'OUTRA999']);

        $rows = relCsv($this->actingAs($this->admin)->get(relUrl('historico-serie', 'csv', ['serie' => ' abc 12345 '])));

        expect(array_column(array_slice($rows, 1), 0))->toBe([$os->code])
            ->and($rows[1][7])->toBe('ABC12345')
            ->and(implode(';', array_merge(...$rows)))->not->toContain($outra->code);
    });

    it('histórico por série acha a série antiga do firearm_snapshot depois de corrigida a ficha', function () {
        $os = osSaida(osEntrada(Owner::factory()->create(), $this->admin), $this->admin);
        Firearm::sole()->update(['serial_number' => 'NOVA0001']);

        foreach (['ABC12345', 'NOVA0001'] as $serie) {
            $rows = relCsv($this->actingAs($this->admin)->get(relUrl('historico-serie', 'csv', ['serie' => $serie])));
            expect(array_column(array_slice($rows, 1), 0))->toBe([$os->code]);
        }
    });
});

describe('viewer', function () {
    it('recebe CSV e XLSX mascarados nos relatórios 1, 3 e 4', function (string $format) {
        $dono = Owner::factory()->create();
        $os = osEntrada($dono, $this->admin);
        $viewer = osUsuario('viewer');
        $read = $format === 'csv' ? relCsv(...) : relXlsx(...);

        foreach ([['armas-presentes', []], ['historico-proprietario', ['owner' => $dono->id]], ['historico-serie', ['serie' => 'ABC12345']]] as [$report, $query]) {
            $rows = $read($this->actingAs($viewer)->get(relUrl($report, $format, $query)));
            $all = implode(';', array_merge(...$rows));

            expect($rows)->toHaveCount(2)
                ->and($all)->toContain($os->code)->toContain('****2345')->toContain('****8899')->toContain('****2211')
                ->not->toContain('ABC12345')->not->toContain('CRAF778899')->not->toContain('GUIA44332211')
                ->not->toContain($dono->document)->not->toContain(Documents::formatDocument($dono->document));
            if ($report !== 'armas-presentes') {
                expect($all)->toContain(Mask::cpf($dono->document));
            }
        }
    })->with(['csv', 'xlsx']);

    it('mascara registro SINARM/SIGMA, CNPJ do dono e não expõe o CPF do responsável', function (string $format) {
        $dono = Owner::factory()->cnpj()->create();
        $os = osEntrada($dono, $this->admin);
        $viewer = osUsuario('viewer');
        $read = $format === 'csv' ? relCsv(...) : relXlsx(...);

        foreach ([['armas-presentes', []], ['historico-proprietario', ['owner' => $dono->id]], ['historico-serie', ['serie' => 'ABC12345']]] as [$report, $query]) {
            $all = implode(';', array_merge(...$read($this->actingAs($viewer)->get(relUrl($report, $format, $query)))));

            expect($all)->toContain($os->code)->not->toContain('REG55667788')
                ->not->toContain($dono->document)->not->toContain(Documents::formatDocument($dono->document))
                ->not->toContain($dono->responsible_cpf)->not->toContain(Documents::formatDocument($dono->responsible_cpf));
            if ($report !== 'armas-presentes') {
                expect($all)->toContain('SINARM ****7788')->toContain('****'.substr($dono->document, -4));
            }
        }
    })->with(['csv', 'xlsx']);

    it('recebe 403 no livro (qualquer formato) e em qualquer PDF', function (string $report, string $format) {
        $this->actingAs(osUsuario('viewer'))
            ->get(relUrl($report, $format, ['de' => '2026-12-01', 'ate' => '2026-12-09', 'owner' => 1, 'serie' => 'X']))
            ->assertForbidden();

        expect(DB::table('activity_log')->where('event', 'book.printed')->exists())->toBeFalse();
    })->with([
        ['livro', 'csv'], ['livro', 'xlsx'], ['livro', 'pdf'],
        ['armas-presentes', 'pdf'], ['historico-proprietario', 'pdf'], ['historico-serie', 'pdf'],
    ]);
});

describe('acesso e validação', function () {
    it('visitante vai para o login e desativado recebe 403', function () {
        $this->get(relUrl('armas-presentes', 'csv'))->assertRedirect(route('filament.admin.auth.login'));

        $this->actingAs(tap(osUsuario('operator'))->update(['is_active' => false]))
            ->get(relUrl('armas-presentes', 'csv'))->assertForbidden();
    });

    it('sem papel e arquivado recebem 403 nos relatórios e na página', function () {
        $arquivado = osUsuario('admin');
        $arquivado->delete();

        foreach ([User::factory()->create(), $arquivado] as $usuario) {
            $this->actingAs($usuario)->get(relUrl('armas-presentes', 'csv'))->assertForbidden();
            Livewire::test(Reports::class)->assertForbidden();
        }
    });

    it('parâmetro inválido ou faltando vira erro de validação, nunca 500', function (string $report, array $query, string $campo) {
        $this->actingAs($this->admin)->from('/admin/relatorios')
            ->get(relUrl($report, 'csv', $query))
            ->assertRedirect('/admin/relatorios')
            ->assertSessionHasErrors($campo);

        expect(DB::table('activity_log')->where('event', 'book.printed')->exists())->toBeFalse();
    })->with([
        'livro sem período' => ['livro', [], 'de'],
        'livro sem fim' => ['livro', ['de' => '2026-12-01'], 'ate'],
        'livro com data inválida' => ['livro', ['de' => '2026-13-45', 'ate' => '2026-12-01'], 'de'],
        'livro com fim antes do início' => ['livro', ['de' => '2026-12-09', 'ate' => '2026-12-01'], 'ate'],
        'dono faltando' => ['historico-proprietario', [], 'owner'],
        'dono não numérico' => ['historico-proprietario', ['owner' => 'abc'], 'owner'],
        'dono enorme' => ['historico-proprietario', ['owner' => '99999999999999999999'], 'owner'],
        'dono inexistente' => ['historico-proprietario', ['owner' => 999999], 'owner'],
        'série faltando' => ['historico-serie', [], 'serie'],
        'série como lista' => ['historico-serie', ['serie' => ['a']], 'serie'],
    ]);
});

describe('página Relatórios', function () {
    it('mostra a cada papel só os links que ele pode baixar', function (string $papel, array $ve, array $naoVe) {
        $this->actingAs(osUsuario($papel));
        // Com todos os filtros preenchidos, todo link visível tem href.
        $page = Livewire::test(Reports::class)->assertOk()
            ->fillForm(['de' => '2026-12-01', 'ate' => '2026-12-09', 'owner' => Owner::factory()->create()->id, 'serie' => 'ABC1']);
        foreach ($ve as $link) {
            $page->assertSeeHtml("relatorios/{$link}");
        }
        foreach ($naoVe as $link) {
            $page->assertDontSeeHtml("relatorios/{$link}");
        }
    })->with([
        'viewer' => ['viewer', ['armas-presentes.csv', 'armas-presentes.xlsx', 'historico-proprietario.csv', 'historico-serie.xlsx'],
            ['livro.csv', 'livro.xlsx', 'livro.pdf', 'armas-presentes.pdf', 'historico-proprietario.pdf', 'historico-serie.pdf']],
        'operator' => ['operator', ['livro.csv', 'livro.xlsx', 'livro.pdf', 'armas-presentes.pdf', 'historico-proprietario.pdf', 'historico-serie.csv'], []],
    ]);

    it('o link do livro leva o período do formulário', function () {
        $this->actingAs($this->admin);

        Livewire::test(Reports::class)
            ->assertActionDisabled(relAcao('livro-csv'))
            ->fillForm(['de' => '2026-12-01', 'ate' => '2026-12-09'])
            ->assertActionEnabled(relAcao('livro-csv'))
            ->assertActionHasUrl(relAcao('livro-csv'), relUrl('livro', 'csv', ['de' => '2026-12-01', 'ate' => '2026-12-09']));
    });
});

describe('página Relatórios: período do livro', function () {
    it('fim antes do início desabilita os três botões do livro, com aviso', function () {
        $this->actingAs($this->admin);

        $page = Livewire::test(Reports::class)->fillForm(['de' => '2026-12-09', 'ate' => '2026-12-01'])
            ->assertSee('A data final (até) é anterior à inicial');
        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            $page->assertActionDisabled(relAcao("livro-{$format}"));
        }
    });

    it('mais de 31 dias desabilita só o PDF do livro, com aviso', function () {
        $this->actingAs($this->admin);

        Livewire::test(Reports::class)->fillForm(['de' => '2026-12-01', 'ate' => '2026-12-31'])
            ->assertActionEnabled(relAcao('livro-pdf'))
            ->assertDontSee('Período acima de 31 dias')
            ->fillForm(['de' => '2026-12-01', 'ate' => '2027-01-01'])
            ->assertActionDisabled(relAcao('livro-pdf'))
            ->assertActionEnabled(relAcao('livro-csv'))->assertActionEnabled(relAcao('livro-xlsx'))
            ->assertSee('Período acima de 31 dias');
    });

    it('data adulterada no estado da tela vira aviso, não erro 500', function () {
        $this->actingAs($this->admin);

        Livewire::test(Reports::class)->set('data.de', 'nao-e-data')->set('data.ate', '2026-12-31')
            ->assertOk()->assertSee('Data inválida')->assertActionDisabled(relAcao('livro-pdf'));
    });

    it('viewer não vê a seção do livro nem os campos de período', function () {
        $this->actingAs(osUsuario('viewer'));

        Livewire::test(Reports::class)->assertOk()
            ->assertDontSee(['2. Livro de entrada e saída', 'Período: de', 'O livro em PDF aceita'])
            ->assertSee('1. Armas presentes agora');
    });
});

/** Ação de link da página: "<relatório>-<formato>", dentro do grupo de ações com a chave do relatório. */
function relAcao(string $nome): TestAction
{
    return TestAction::make($nome)->schemaComponent(preg_replace('/-(csv|xlsx|pdf)$/', '', $nome), 'content');
}
