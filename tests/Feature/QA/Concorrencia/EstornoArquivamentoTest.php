<?php

/*
 * Concorrência real (dois processos, duas conexões): estorno de uma saída x arquivamento do dono.
 * Invariante: dono arquivado nunca fica com OS aberta. O FOR SHARE na leitura do dono, no estorno,
 * serializa as duas transações; sem ele, o cenário "estorno primeiro" termina com dono arquivado e OS aberta.
 * Sem RefreshDatabase: os dados precisam estar commitados para os filhos verem.
 */

use App\Enums\ServiceOrderStatus;
use App\Exceptions\ArchiveNotAllowedException;
use App\Exceptions\ReversalNotAllowedException;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Process\InvokedProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

beforeEach(function () {
    Artisan::call('migrate:fresh');
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = osUsuario('admin');
    $this->dono = Owner::factory()->create();
    $this->os = osSaida(osEntrada($this->dono, $this->admin), $this->admin);
    $this->saida = FirearmMovement::where('service_order_id', $this->os->id)->where('direction', 'out')->sole();
    $this->pasta = storage_path('framework/testing/conc-'.uniqid());
    File::ensureDirectoryExists($this->pasta);
});

afterEach(function () {
    File::deleteDirectory($this->pasta);
    Artisan::call('migrate:fresh'); // o livro é imutável (trigger barra DELETE/TRUNCATE); o DROP funciona
});

function eaFilho(object $t, string $papel, bool $pausar): InvokedProcess
{
    $db = config('database.connections.pgsql');

    // Credenciais só no ambiente do filho, nunca na linha de comando.
    return Process::path(base_path())->timeout(30)->env([
        'APP_ENV' => 'testing', 'CACHE_STORE' => 'array',
        'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'],
        'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password'],
        'DB_SEARCH_PATH' => $db['search_path'],
    ])->start([
        PHP_BINARY, 'tests/Feature/QA/Concorrencia/workers/estorno_arquivamento.php',
        $papel, $pausar ? '1' : '0', (string) $t->dono->id, (string) $t->saida->id, (string) $t->admin->id, $t->pasta,
    ]);
}

/** Espera uma condição até $segundos; devolve se ela ficou verdadeira. */
function eaEsperar(callable $condicao, float $segundos): bool
{
    $limite = microtime(true) + $segundos;
    while (microtime(true) < $limite) {
        if ($condicao()) {
            return true;
        }
        usleep(50_000);
    }

    return false;
}

function eaAlguemEsperandoLock(): bool
{
    return DB::selectOne(
        "select count(*) as n from pg_stat_activity
         where datname = current_database() and wait_event_type = 'Lock' and pid <> pg_backend_pid()"
    )->n > 0;
}

function eaResultado(InvokedProcess $p): array
{
    $r = $p->wait();

    return json_decode(trim($r->output()), true) ?? ['ok' => null, 'saida' => $r->output(), 'erro' => $r->errorOutput()];
}

/**
 * Roda $primeiro até o ponto de pausa, inicia $segundo, prova que ele bloqueou em Lock e libera o primeiro.
 *
 * @return array{0: array, 1: array, 2: bool} resultado do primeiro, do segundo e se houve bloqueio
 */
function eaCorrida(object $t, string $primeiro, string $segundo): array
{
    $p1 = eaFilho($t, $primeiro, true);
    eaEsperar(fn () => file_exists("{$t->pasta}/pausado-$primeiro") || ! $p1->running(), 20);
    if (! file_exists("{$t->pasta}/pausado-$primeiro")) {
        file_put_contents("{$t->pasta}/pode-commitar", '1');
        $t->fail("O filho '$primeiro' não chegou ao ponto de pausa: ".json_encode(eaResultado($p1)));
    }

    $p2 = eaFilho($t, $segundo, false);
    $bloqueou = eaEsperar(fn () => eaAlguemEsperandoLock(), 10);
    file_put_contents("{$t->pasta}/pode-commitar", '1'); // libera sempre, mesmo sem bloqueio: o teste não trava

    return [eaResultado($p1), eaResultado($p2), $bloqueou];
}

function eaInvariante(): int
{
    return ServiceOrder::where('status', ServiceOrderStatus::Open)
        ->whereIn('owner_id', Owner::onlyTrashed()->select('id'))->count();
}

it('arquivamento primeiro: o estorno espera, vê o dono arquivado e é recusado', function () {
    [$arq, $est, $bloqueou] = eaCorrida($this, 'arquivamento', 'estorno');

    expect($bloqueou)->toBeTrue('O estorno não ficou bloqueado em Lock: o entrelaçamento não foi provado.')
        ->and($arq)->toMatchArray(['ok' => true])
        ->and($est)->toMatchArray(['ok' => false, 'classe' => ReversalNotAllowedException::class])
        ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Delivered)
        ->and(Owner::withTrashed()->find($this->dono->id)->trashed())->toBeTrue()
        ->and(eaInvariante())->toBe(0, 'Dono arquivado com OS aberta.');
})->group('concorrencia');

it('estorno primeiro: o arquivamento espera, vê a OS reaberta e é recusado', function () {
    [$est, $arq, $bloqueou] = eaCorrida($this, 'estorno', 'arquivamento');

    expect(eaInvariante())->toBe(0, 'Dono arquivado com OS aberta.')
        ->and($bloqueou)->toBeTrue('O arquivamento não ficou bloqueado em Lock: o entrelaçamento não foi provado.')
        ->and($est)->toMatchArray(['ok' => true])
        ->and($arq)->toMatchArray(['ok' => false, 'classe' => ArchiveNotAllowedException::class])
        ->and($this->os->fresh()->status)->toBe(ServiceOrderStatus::Open)
        ->and(Owner::withTrashed()->find($this->dono->id)->trashed())->toBeFalse();
})->group('concorrencia');
