<?php

use App\Actions\Custody\RegisterFirearmExitAction;
use App\Actions\Custody\ReverseFirearmMovementAction;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\TransitDocType;
use App\Models\User;
use App\Filament\Resources\ServiceOrders\Pages\ViewServiceOrder;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Support\Documents;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['company.privacy_contact' => 'privacidade@oficina.test']);
    $this->admin = osUsuario('admin');
    $this->dono = Owner::factory()->create();
});

function termoEstornar(ServiceOrder $os, string $motivo): ServiceOrder
{
    $mov = $os->movements()->where('is_reversal', false)->latest('id')->first();
    app(ReverseFirearmMovementAction::class)->execute($mov, $motivo, osUsuario('admin'));

    return $os->fresh();
}

describe('conteúdo', function () {
    it('termo de recebimento traz todos os campos do snapshot, assinaturas e o rodapé de privacidade', function () {
        $os = osEntrada($this->dono, $this->admin);
        $nome = $this->dono->name;
        // Cadastro atual muda; o termo continua com o snapshot da entrada.
        $this->dono->update(['name' => 'Nome Novo Depois']);

        $this->actingAs(osUsuario('operator'))->get(route('terms.receipt', $os))->assertOk()
            ->assertSee([$os->code, $os->received_at->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                $nome, Documents::formatDocument($this->dono->document), 'Pistola', 'TAURUS', 'G2C', '9MM', 'ABC12345', 'SINARM', 'REG55667788',
                'CRAF778899', '01/01/2030', 'Guia de tráfego (PF)', 'GUIA44332211', 'PF', '01/01/2027',
                'Guia retida / cópia do porte arquivada', 'Limpeza geral', 'Cliente: '.$nome, 'Operador: '.$this->admin->name,
                'privacidade@oficina.test'])
            ->assertDontSee(['Nome Novo Depois', 'DOCUMENTO ESTORNADO']);
    });

    it('termo de entrega traz a saída do delivery_snapshot e do occurred_at do movimento', function () {
        $os = osSaida(osEntrada($this->dono, $this->admin), $this->admin);
        $saida = $os->movements()->where('direction', 'out')->sole();

        $this->actingAs($this->admin)->get(route('terms.delivery', $os))->assertOk()
            ->assertSee([$os->code, 'ABC12345', 'CRAF778899', 'Limpeza geral', 'Troca de mola',
                $saida->occurred_at->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                'Quem Retira', Documents::formatDocument($this->dono->document), 'RG 99.888.777-6', 'RET66554433', '01/02/2027',
                'Quem retirou: Quem Retira', 'Operador: '.$this->admin->name])
            ->assertDontSee('DOCUMENTO ESTORNADO');
    });

    it('PDF dos dois termos', function () {
        $os = osSaida(osEntrada($this->dono, $this->admin), $this->admin);

        foreach (['terms.receipt.pdf', 'terms.delivery.pdf'] as $rota) {
            $r = $this->actingAs($this->admin)->get(route($rota, $os))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            expect(str_starts_with($r->getContent(), '%PDF'))->toBeTrue();
        }
    });

    it('dono CNPJ: documento e CPF do responsável e de quem retirou saem formatados', function () {
        $dono = Owner::factory()->cnpj()->create();
        $os = osSaida(osEntrada($dono, $this->admin), $this->admin);
        $cnpj = Documents::formatDocument($dono->document);
        $cpf = Documents::formatDocument($dono->responsible_cpf);

        $this->actingAs($this->admin)->get(route('terms.receipt', $os))->assertOk()->assertSee([$cnpj, 'CPF '.$cpf]);
        $this->actingAs($this->admin)->get(route('terms.delivery', $os))->assertOk()->assertSee([$cnpj, 'CPF '.$cpf, '<td>'.$cpf.'</td>'], false);
    });

    it('{order} não numérico ou acima do BIGINT dá 404, não 500', function () {
        foreach (['abc', '0', '99999999999999999999'] as $id) {
            foreach (['termo-recebimento', 'termo-recebimento.pdf', 'termo-entrega', 'termo-entrega.pdf'] as $termo) {
                $this->actingAs($this->admin)->get("os/{$id}/{$termo}")->assertNotFound();
            }
        }
    });

    it('porte, guia não arquivada e validades nulas', function () {
        $os = osEntrada($this->dono, $this->admin, ['transitDocType' => TransitDocType::Porte, 'transitDocArchived' => false,
            'crafValidUntil' => null, 'transitDocValidUntil' => null]);

        $this->actingAs($this->admin)->get(route('terms.receipt', $os))->assertOk()
            ->assertSeeInOrder(['Porte de arma', 'Validade', 'sem vencimento', 'Guia retida / cópia do porte arquivada', 'não'])
            ->assertDontSee(['01/01/2030', '01/01/2027']);
    });

    it('termo de entrega sem guia de retorno: sai sem a linha da guia', function () {
        $os = osEntrada($this->dono, $this->admin);
        app(RegisterFirearmExitAction::class)->execute($os, new RegisterFirearmExitData(
            servicePerformed: 'Troca de mola', deliveredToName: 'Quem Retira', deliveredToDocument: $os->owner_snapshot['document'],
            deliveredToIdDoc: 'RG 99.888.777-6', returnTransitDocNumber: null, returnTransitDocValidUntil: null,
        ), $this->admin);

        // A view omite a linha quando não há guia (contrato: "guia de retorno se houver").
        $this->actingAs($this->admin)->get(route('terms.delivery', $os))->assertOk()
            ->assertSee(['Quem Retira', 'Troca de mola'])->assertDontSee(['Guia de retorno', 'RET66554433']);
    });

    it('cabeçalho traz o logo só quando configurado', function () {
        $os = osEntrada($this->dono, $this->admin);
        $logo = 'images/logo-termo-'.bin2hex(random_bytes(6)).'.png';
        $logoAbs = public_path($logo);
        @mkdir(dirname($logoAbs), 0777, true);
        file_put_contents($logoAbs, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        try {
            config(['company.logo_path' => $logo]);
            $this->actingAs($this->admin)->get(route('terms.receipt', $os))->assertOk()
                ->assertSee('<img src="'.asset($logo).'"', false);
            $r = $this->actingAs($this->admin)->get(route('terms.receipt.pdf', $os))->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            expect(str_starts_with($r->getContent(), '%PDF'))->toBeTrue();

            config(['company.logo_path' => null]);
            $this->actingAs($this->admin)->get(route('terms.receipt', $os))->assertOk()->assertDontSee('<img', false);
        } finally {
            @unlink($logoAbs);
        }
    });

    it('cabeçalho rejeita path traversal e arquivo inexistente no logo', function (string $caminho) {
        $os = osEntrada($this->dono, $this->admin);
        config(['company.logo_path' => $caminho]);

        $this->actingAs($this->admin)->get(route('terms.receipt', $os))->assertOk()->assertDontSee('<img', false);
    })->with([
        'path traversal' => '../.env',
        'arquivo inexistente' => 'images/nao-existe-termo.png',
    ]);

    it('cabeçalho não deixa separador sobrando quando o telefone está vazio', function (?string $telefone) {
        $os = osEntrada($this->dono, $this->admin);
        config([
            'company.cnpj' => '12.345.678/0001-99',
            'company.address' => 'Rua Exemplo, 100',
            'company.phone' => $telefone,
        ]);

        $this->actingAs($this->admin)->get(route('terms.receipt', $os))->assertOk()
            ->assertSee('CNPJ 12.345.678/0001-99 · Rua Exemplo, 100<br>', false)
            ->assertDontSee('Rua Exemplo, 100 ·');
    })->with(['vazio' => '', 'nulo' => null]);

    it('termo de entrega sem saída responde 404', function () {
        $os = osEntrada($this->dono, $this->admin);

        $this->actingAs($this->admin)->get(route('terms.delivery', $os))->assertNotFound();
        $this->actingAs($this->admin)->get(route('terms.delivery.pdf', $os))->assertNotFound();
    });
});

describe('marca d\'água de estorno (F4-004, F4-018)', function () {
    it('OS com entrada estornada: recebimento marcado com o motivo; entrega sem saída dá 404', function () {
        $os = termoEstornar(osEntrada($this->dono, $this->admin), 'Entrada registrada por engano');

        $this->actingAs($this->admin)->get(route('terms.receipt', $os))->assertOk()
            ->assertSee(['DOCUMENTO ESTORNADO', 'Entrada registrada por engano']);
        $this->actingAs($this->admin)->get(route('terms.receipt.pdf', $os))->assertOk();
        $this->actingAs($this->admin)->get(route('terms.delivery', $os))->assertNotFound();
    });

    it('saída estornada: entrega marcada com os dados do snapshot; recebimento da OS reaberta sem marca', function () {
        $os = termoEstornar(osSaida(osEntrada($this->dono, $this->admin), $this->admin), 'Arma continua na oficina');
        expect($os->delivered_to_name)->toBeNull();

        $this->actingAs($this->admin)->get(route('terms.delivery', $os))->assertOk()
            ->assertSee(['DOCUMENTO ESTORNADO', 'Arma continua na oficina', 'Troca de mola', 'Quem Retira', 'RET66554433']);
        $this->actingAs($this->admin)->get(route('terms.receipt', $os))->assertOk()->assertDontSee('DOCUMENTO ESTORNADO');
    });


    it('nova saída depois do estorno da anterior: entrega mostra a última, sem marca', function () {
        $os = termoEstornar(osSaida(osEntrada($this->dono, $this->admin), $this->admin), 'Arma continua na oficina');
        $os = osSaida($os, $this->admin);

        $this->actingAs($this->admin)->get(route('terms.delivery', $os))->assertOk()->assertDontSee('DOCUMENTO ESTORNADO');
    });
});

it('term.printed em toda impressão, só com id e código da OS', function () {
    $os = osSaida(osEntrada($this->dono, $this->admin), $this->admin);

    foreach (['terms.receipt', 'terms.receipt.pdf', 'terms.delivery', 'terms.delivery.pdf'] as $rota) {
        $this->actingAs($this->admin)->get(route($rota, $os))->assertOk();
    }

    $eventos = DB::table('activity_log')->where('event', 'term.printed')->get();
    expect($eventos)->toHaveCount(4);
    foreach ($eventos as $e) {
        expect(json_decode($e->properties, true))->toEqual(['service_order_id' => $os->id, 'code' => $os->code]);
    }
});

describe('acesso', function () {
    beforeEach(function () {
        $this->os = osSaida(osEntrada($this->dono, $this->admin), $this->admin);
        $this->rotas = ['terms.receipt', 'terms.receipt.pdf', 'terms.delivery', 'terms.delivery.pdf'];
    });

    it('viewer, sem papel, desativado e arquivado recebem 403', function () {
        $desativado = osUsuario('operator');
        $desativado->update(['is_active' => false]);
        $arquivado = osUsuario('admin');
        $arquivado->delete();

        foreach ([osUsuario('viewer'), User::factory()->create(), $desativado, $arquivado] as $usuario) {
            foreach ($this->rotas as $rota) {
                $this->actingAs($usuario)->get(route($rota, $this->os))->assertForbidden();
            }
        }
        expect(DB::table('activity_log')->where('event', 'term.printed')->count())->toBe(0);
    });

    it('desativado recebe 403 mesmo em OS inexistente (não revela se a OS existe)', function () {
        $desativado = osUsuario('operator');
        $desativado->update(['is_active' => false]);

        $this->actingAs($desativado)->get('os/999999/termo-recebimento')->assertForbidden();
    });

    it('troca de senha encerra a sessão antiga também fora do painel (auth.session)', function () {
        foreach ([route('terms.receipt', $this->os), route('reports.export', ['report' => 'armas-presentes', 'format' => 'csv'])] as $url) {
            $operador = osUsuario('operator');
            $this->actingAs($operador)->get($url)->assertOk();

            $operador->update(['password' => 'outra-senha-forte-123']);

            $this->get($url)->assertRedirect(route('filament.admin.auth.login'));
        }
    });

    it('visitante vai para o login do Filament', function () {
        foreach ($this->rotas as $rota) {
            $this->get(route($rota, $this->os))->assertRedirect(route('filament.admin.auth.login'));
        }
    });
});

describe('botões na tela da OS', function () {
    it('staff vê o de recebimento; o de entrega só com saída normal; viewer não vê', function () {
        $os = osEntrada($this->dono, $this->admin);
        foreach (['admin', 'operator'] as $papel) {
            Livewire::actingAs(osUsuario($papel))->test(ViewServiceOrder::class, ['record' => $os->id])
                ->assertActionVisible('receiptTerm')->assertActionHidden('deliveryTerm')
                ->assertActionHasUrl('receiptTerm', route('terms.receipt.pdf', $os))
                ->assertActionShouldOpenUrlInNewTab('receiptTerm');
        }

        $os = osSaida($os, $this->admin);
        Livewire::actingAs(osUsuario('operator'))->test(ViewServiceOrder::class, ['record' => $os->id])
            ->assertActionVisible('deliveryTerm')->assertActionHasUrl('deliveryTerm', route('terms.delivery.pdf', $os));
        Livewire::actingAs(osUsuario('viewer'))->test(ViewServiceOrder::class, ['record' => $os->id])
            ->assertActionHidden('receiptTerm')->assertActionHidden('deliveryTerm');
    });

    it('depois do estorno da saída o de entrega continua visível (o out original segue normal; termo sai marcado, F4-018)', function () {
        $os = termoEstornar(osSaida(osEntrada($this->dono, $this->admin), $this->admin), 'Arma continua na oficina');

        Livewire::actingAs($this->admin)->test(ViewServiceOrder::class, ['record' => $os->id])
            ->assertActionVisible('deliveryTerm')->assertActionHasUrl('deliveryTerm', route('terms.delivery.pdf', $os));
    });
});
