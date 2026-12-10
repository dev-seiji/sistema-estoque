<?php

// Concorrência real, cenário 1: duas entradas de armas novas do mesmo dono em duas conexões (dois processos PHP).
// Sem RefreshDatabase: os dados precisam estar commitados para os filhos verem.
// O livro firearm_movements barra DELETE/TRUNCATE por trigger; o DROP do migrate:fresh limpa.

use App\Enums\MovementDirection;
use App\Enums\ServiceOrderStatus;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    Artisan::call('migrate:fresh');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->sinais = storage_path('framework/testing/conc-'.uniqid());
    File::ensureDirectoryExists($this->sinais);
});

afterEach(function () {
    File::deleteDirectory($this->sinais);
    Artisan::call('migrate:fresh');
});

function concDeadlocks(): int
{
    DB::select('SELECT pg_stat_clear_snapshot()');

    return (int) DB::scalar('SELECT deadlocks FROM pg_stat_database WHERE datname = current_database()');
}

it('duas entradas de armas novas do mesmo dono ao mesmo tempo terminam sem deadlock nem retry', function () {
    $dono = Owner::factory()->create();
    $ator = User::factory()->create()->assignRole('operator');

    $db = config('database.connections.pgsql');
    $env = [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $db['host'], 'DB_PORT' => $db['port'],
        'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password'], 'DB_SEARCH_PATH' => $db['search_path'],
    ];
    $worker = __DIR__.'/workers/entrada.php';

    $antes = concDeadlocks();

    $filhos = [];
    foreach (['A' => ['CONC0001', 'B'], 'B' => ['CONC0002', 'A']] as $eu => [$serie, $outro]) {
        $filhos[$eu] = Process::path(base_path())->env($env)->timeout(30)
            ->start([PHP_BINARY, $worker, $dono->id, $ator->id, $serie, $eu, $outro, $this->sinais]);
    }

    $saidas = [];
    foreach ($filhos as $eu => $filho) {
        $r = $filho->wait();
        $linha = collect(explode("\n", trim($r->output())))->last();
        $saidas[$eu] = json_decode($linha, true)
            ?? throw new RuntimeException("Filho $eu sem JSON (exit {$r->exitCode()}): ".$r->output().$r->errorOutput());
    }

    $depois = concDeadlocks();

    // 1. Os dois com sucesso, cada um com exatamente 1 created (mais de 1 = deadlock e retry).
    // 2. Nenhum deadlock novo no banco de teste. Juntos, para a falha mostrar as duas provas.
    $resumo = ['novos_deadlocks' => $depois - $antes]
        + array_map(fn (array $s) => Arr::only($s, ['ok', 'criados', 'classe', 'codigo', 'mensagem']), $saidas);
    expect($resumo)->toBe([
        'novos_deadlocks' => 0, 'A' => ['ok' => true, 'criados' => 1], 'B' => ['ok' => true, 'criados' => 1],
    ]);

    // 3. Estado final: 2 OS abertas com códigos distintos, 2 armas, 2 entradas no livro.
    $codigos = ServiceOrder::where('owner_id', $dono->id)->where('status', ServiceOrderStatus::Open)->pluck('code');
    $armas = Firearm::where('owner_id', $dono->id)->pluck('id');

    expect($codigos)->toHaveCount(2)
        ->and($codigos->unique())->toHaveCount(2)
        ->and($armas)->toHaveCount(2)
        ->and(FirearmMovement::whereIn('firearm_id', $armas)->where('direction', MovementDirection::In)->count())->toBe(2);
})->group('concorrencia');
