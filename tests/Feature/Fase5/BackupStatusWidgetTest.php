<?php

use App\Filament\Widgets\BackupStatusWidget;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->log = storage_path('framework/testing/backup-'.uniqid().'.log');
    config(['backup.log_path' => $this->log]);
    // Quarta-feira, 09/12/2026.
    Carbon::setTestNow(Carbon::parse('2026-12-09 10:00', 'America/Sao_Paulo'));
});

afterEach(function () {
    @unlink($this->log);
    Carbon::setTestNow();
});

function bkLog(string $path, string $conteudo): void
{
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $conteudo);
}

function bkWidget(User $admin)
{
    return Livewire::actingAs($admin)->test(BackupStatusWidget::class);
}

// A cor só aparece na descrição do Stat; sem polling (contrato).
function bkPerigo(User $admin)
{
    return bkWidget($admin)->assertSeeHtml('fi-color-danger')->assertDontSeeHtml('fi-color-success')->assertDontSeeHtml('wire:poll');
}

function bkOk(User $admin)
{
    return bkWidget($admin)->assertSeeHtml('fi-color-success')->assertDontSeeHtml('fi-color-danger')->assertDontSeeHtml('wire:poll');
}

describe('quem vê', function () {
    it('só o admin', function () {
        foreach (['admin' => true, 'operator' => false, 'viewer' => false] as $papel => $ve) {
            $this->actingAs(User::factory()->create()->assignRole($papel));
            expect(BackupStatusWidget::canView())->toBe($ve, $papel);
        }
        $this->actingAs(User::factory()->create());
        expect(BackupStatusWidget::canView())->toBeFalse();
        auth()->logout();
        expect(BackupStatusWidget::canView())->toBeFalse();
    });

    it('o componente dá 403 a quem não é admin ativo', function (string $quem) {
        $usuario = match ($quem) {
            'operator', 'viewer' => User::factory()->create()->assignRole($quem),
            'admin desativado' => tap($this->admin)->update(['is_active' => false]),
            'admin arquivado' => tap($this->admin)->delete(),
            'visitante' => null,
        };
        if ($usuario) {
            $this->actingAs($usuario);
        }
        Livewire::test(BackupStatusWidget::class)->assertForbidden();
    })->with(['operator', 'viewer', 'admin desativado', 'admin arquivado', 'visitante']);

    it('o painel mostra o widget ao admin e esconde do operador e do viewer', function () {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSeeLivewire(BackupStatusWidget::class);
        foreach (['operator', 'viewer'] as $papel) {
            $this->actingAs(User::factory()->create()->assignRole($papel))->get('/admin')->assertOk()
                ->assertDontSeeLivewire(BackupStatusWidget::class);
        }
    });
});

describe('alerta (perigo)', function () {
    it('log ausente', function () {
        bkPerigo($this->admin)->assertSee('Log do backup não encontrado')->assertDontSee('Último backup:');
    });

    it('log ilegível (o caminho é uma pasta)', function () {
        $pasta = storage_path('framework/testing');
        @mkdir($pasta, 0777, true);
        expect(is_dir($pasta))->toBeTrue();
        config(['backup.log_path' => $pasta]);
        bkPerigo($this->admin)->assertSee('Log do backup não encontrado');
    });

    it('sem nenhuma linha OK', function (string $conteudo) {
        bkLog($this->log, $conteudo);
        bkPerigo($this->admin)->assertSee('Nenhum backup concluído no log');
    })->with([
        'vazio' => [''],
        'só erros' => ["2026-12-09T12:30:05-03:00 ERRO pg_dump saiu com codigo 1\n"],
        'só lixo' => ["qualquer coisa\n\n2026-13-45T99:00:00-03:00 OK x\n"],
    ]);

    it('só erros: mostra a mensagem do último ERRO', function () {
        bkLog($this->log, "2026-12-09T12:30:05-03:00 ERRO pg_dump saiu com codigo 1\n");
        bkPerigo($this->admin)->assertSee('Nenhum backup concluído no log')->assertSee('pg_dump saiu com codigo 1');
    });

    it('ERRO sem mensagem ainda acende', function () {
        bkLog($this->log, "2026-12-09T08:00:00-03:00 OK estoque.tar.gpg\n2026-12-09T09:45:02-03:00 ERRO\n");
        bkPerigo($this->admin)->assertSee('O último backup falhou')->assertSee('Confira a tarefa de backup no Agendador');
    });

    it('a última linha é ERRO, mesmo com OK antes no mesmo dia', function () {
        bkLog($this->log, "2026-12-09T08:00:00-03:00 OK estoque_2026-12-09_0800.tar.gpg\n2026-12-09T09:45:02-03:00 ERRO pg_dump saiu com codigo 1\n");
        bkPerigo($this->admin)->assertSee('O último backup falhou')->assertSee('pg_dump saiu com codigo 1');
    });

    it('último OK antes do início do dia útil anterior', function () {
        bkLog($this->log, "2026-12-07T23:59:00-03:00 OK estoque_2026-12-07_2359.tar.gpg\n");
        bkPerigo($this->admin)->assertSee('Backup atrasado')->assertSee('Último backup: 07/12/2026 23:59');
    });

    it('na segunda, OK de quinta já é atraso', function () {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00', 'America/Sao_Paulo'));
        bkLog($this->log, "2026-12-03T18:00:00-03:00 OK estoque_2026-12-03_1800.tar.gpg\n");
        bkPerigo($this->admin)->assertSee('Backup atrasado');
    });

    it('no fim de semana, OK de quinta já é atraso', function (string $agora) {
        Carbon::setTestNow(Carbon::parse($agora, 'America/Sao_Paulo'));
        bkLog($this->log, "2026-12-10T23:59:00-03:00 OK estoque_2026-12-10_2359.tar.gpg\n");
        bkPerigo($this->admin)->assertSee('Backup atrasado');
    })->with(['sábado' => ['2026-12-12 10:00'], 'domingo' => ['2026-12-13 10:00']]);
});

describe('ok', function () {
    it('OK no dia útil anterior mostra a data e hora', function () {
        bkLog($this->log, "2026-12-08T00:00:00-03:00 OK estoque_2026-12-08_0000.tar.gpg\n");
        bkOk($this->admin)->assertSee('Último backup: 08/12/2026 00:00')->assertDontSee('Backup atrasado');
    });

    it('na segunda, OK da sexta basta', function () {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00', 'America/Sao_Paulo'));
        bkLog($this->log, "2026-12-04T17:45:02-03:00 OK estoque_2026-12-04_1745.tar.gpg\n");
        bkOk($this->admin)->assertSee('Último backup: 04/12/2026 17:45')->assertDontSee('Backup atrasado');
    });

    it('no fim de semana, OK da sexta basta', function (string $agora) {
        Carbon::setTestNow(Carbon::parse($agora, 'America/Sao_Paulo'));
        bkLog($this->log, "2026-12-11T00:00:00-03:00 OK estoque_2026-12-11_0000.tar.gpg\n");
        bkOk($this->admin)->assertSee('Último backup: 11/12/2026 00:00');
    })->with(['sábado' => ['2026-12-12 10:00'], 'domingo' => ['2026-12-13 23:00']]);

    it('ERRO seguido de OK volta ao normal', function () {
        bkLog($this->log, "2026-12-09T08:00:00-03:00 ERRO pg_dump saiu com codigo 1\n2026-12-09T09:00:00-03:00 OK estoque_2026-12-09_0900.tar.gpg\n");
        bkOk($this->admin)->assertSee('Último backup: 09/12/2026 09:00')->assertDontSee('falhou');
    });

    it('OK sem mensagem ainda pinta de verde', function () {
        bkLog($this->log, "2026-12-09T09:00:00-03:00 OK\n");
        bkOk($this->admin)->assertSee('Backup em dia');
    });

    it('mostra no fuso do app quando o log vem em UTC', function () {
        bkLog($this->log, "2026-12-09T15:30:05+00:00 OK estoque.tar.gpg\n");
        bkOk($this->admin)->assertSee('Último backup: 09/12/2026 12:30');
    });

    it('ignora o BOM, CRLF, linhas em branco e malformadas', function () {
        bkLog($this->log, "\u{FEFF}2026-12-09T12:30:05-03:00 OK estoque_2026-12-09_1230.tar.gpg\r\n\r\n   \r\nlixo ERRO sem data\r\nERRO\r\n");
        bkOk($this->admin)->assertSee('Último backup: 09/12/2026 12:30')->assertDontSee('falhou');
    });

    it('BOM na única linha OK é lido', function () {
        bkLog($this->log, "\u{FEFF}2026-12-08T12:00:00-03:00 OK primeiro.tar.gpg\n");
        expect(BackupStatusWidget::readLines($this->log))->toHaveCount(1)
            ->and(BackupStatusWidget::readLines($this->log)[0]['message'])->toBe('primeiro.tar.gpg');
    });
});

it('arquivo grande: lê só o final', function () {
    $linha = "2026-12-01T12:00:00-03:00 OK estoque_antigo.tar.gpg\n";
    $total = intdiv(BackupStatusWidget::TAIL_BYTES * 3, strlen($linha));
    bkLog($this->log, "2026-12-01T08:00:00-03:00 OK primeira.tar.gpg\n".str_repeat($linha, $total)
        ."2026-12-09T08:00:00-03:00 OK estoque_2026-12-09_0800.tar.gpg\n");

    $linhas = BackupStatusWidget::readLines($this->log);
    expect(filesize($this->log))->toBeGreaterThan(3 * BackupStatusWidget::TAIL_BYTES)
        ->and(count($linhas))->toBeLessThanOrEqual(intdiv(BackupStatusWidget::TAIL_BYTES, strlen($linha)) + 1)
        ->and(collect($linhas)->pluck('message'))->not->toContain('primeira.tar.gpg')
        ->and(end($linhas)['message'])->toBe('estoque_2026-12-09_0800.tar.gpg');
    bkOk($this->admin)->assertSee('Último backup: 09/12/2026 08:00');
});

it('config: BACKUP_LOG_PATH vazio ou ausente cai no caminho do cliente', function (?string $valor) {
    $antes = [getenv('BACKUP_LOG_PATH'), $_SERVER['BACKUP_LOG_PATH'] ?? null, $_ENV['BACKUP_LOG_PATH'] ?? null];
    try {
        unset($_SERVER['BACKUP_LOG_PATH'], $_ENV['BACKUP_LOG_PATH']);
        putenv('BACKUP_LOG_PATH');
        if ($valor !== null) {
            $_SERVER['BACKUP_LOG_PATH'] = $_ENV['BACKUP_LOG_PATH'] = $valor;
            putenv("BACKUP_LOG_PATH={$valor}");
        }
        expect((require config_path('backup.php'))['log_path'])->toBe('C:\ProgramData\SistemaEstoque\logs\backup.log');
    } finally {
        putenv($antes[0] === false ? 'BACKUP_LOG_PATH' : "BACKUP_LOG_PATH={$antes[0]}");
        unset($_SERVER['BACKUP_LOG_PATH'], $_ENV['BACKUP_LOG_PATH']);
        if ($antes[1] !== null) {
            $_SERVER['BACKUP_LOG_PATH'] = $antes[1];
        }
        if ($antes[2] !== null) {
            $_ENV['BACKUP_LOG_PATH'] = $antes[2];
        }
    }
})->with(['vazio' => [''], 'ausente' => [null]]);
