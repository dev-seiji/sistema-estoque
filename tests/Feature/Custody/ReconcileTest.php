<?php

use App\Models\FirearmReconciliation;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Cenário por SQL (sem as Actions de entrada): arma presente, com OS aberta, movimento 'in' e ponteiro certo.
function armaPresenteConciliacao(int $userId, int $ownerId, string $serial): array
{
    $firearm = DB::table('firearms')->insertGetId([
        'owner_id' => $ownerId, 'type' => 'pistola', 'brand' => 'MARCA TESTE', 'model' => 'MODELO X',
        'caliber' => '9MM', 'serial_number' => $serial, 'registry_system' => 'sinarm', 'registry_number' => '000000',
    ]);
    $os = DB::table('service_orders')->insertGetId([
        'code' => 'OS-2026-'.$serial, 'firearm_id' => $firearm, 'owner_id' => $ownerId,
        'owner_snapshot' => json_encode(['document_type' => 'cpf', 'document' => '52998224725', 'name' => 'Fulano de Teste',
            'responsible_name' => null, 'responsible_cpf' => null]),
        'firearm_snapshot' => json_encode(['type' => 'pistola', 'brand' => 'MARCA TESTE', 'model' => 'MODELO X', 'caliber' => '9MM',
            'serial_number' => $serial, 'registry_system' => 'sinarm', 'registry_number' => '000000']),
        'craf_number' => 'CRAF-TESTE', 'transit_doc_type' => 'guia_pf', 'transit_doc_number' => 'GUIA-TESTE',
        'transit_doc_issuer' => 'PF', 'transit_doc_archived' => true, 'service_requested' => 'Limpeza de teste',
        'status' => 'open', 'received_at' => now(), 'created_by' => $userId,
    ]);
    DB::table('firearm_movements')->insert([
        'service_order_id' => $os, 'firearm_id' => $firearm, 'direction' => 'in', 'occurred_at' => now(), 'created_by' => $userId,
    ]);
    DB::table('firearms')->where('id', $firearm)->update(['open_service_order_id' => $os]);

    return ['firearm' => $firearm, 'os' => $os];
}

function cenarioConciliacao(): array
{
    $user = DB::table('users')->insertGetId(['name' => 'Usuário Teste', 'email' => 'teste@example.test', 'password' => 'x']);
    $owner = DB::table('owners')->insertGetId(['document_type' => 'cpf', 'document' => '52998224725', 'name' => 'Fulano de Teste']);

    return ['a' => armaPresenteConciliacao($user, $owner, 'AAA111'), 'b' => armaPresenteConciliacao($user, $owner, 'BBB222')];
}

// A arma A passa a apontar para a OS da arma B (erro só possível por SQL direto).
function ponteiroErradoConciliacao(array $c): void
{
    DB::table('firearms')->where('id', $c['a']['firearm'])->update(['open_service_order_id' => $c['b']['os']]);
}

it('sem divergência devolve 0 e grava a conciliação', function () {
    cenarioConciliacao();

    $this->artisan('firearms:reconcile')->assertExitCode(0);

    $rec = FirearmReconciliation::sole();
    expect($rec->status)->toBe('ok')
        ->and($rec->firearms_checked)->toBe(2)
        ->and($rec->discrepancies_found)->toBe(0)
        ->and($rec->details)->toBe([])
        ->and($rec->triggered_by)->toBeNull();
});

it('detecta ponteiro errado e OS aberta órfã sem corrigir nada', function () {
    $c = cenarioConciliacao();
    ponteiroErradoConciliacao($c);

    $this->artisan('firearms:reconcile')->assertExitCode(1);

    $rec = FirearmReconciliation::sole();
    $base = ['firearm_id' => $c['a']['firearm'], 'expected_open_service_order_id' => $c['a']['os'], 'actual_open_service_order_id' => $c['b']['os']];

    expect($rec->status)->toBe('mismatch_detected')
        ->and($rec->discrepancies_found)->toBe(3)
        // toEqual: o JSONB reordena as chaves de cada objeto; a ordem da lista é a do percurso.
        ->and($rec->details)->toEqual([
            ['kind' => 'ledger_mismatch', 'service_order_id' => $c['a']['os']] + $base,
            ['kind' => 'pointer_to_closed_or_foreign_os', 'service_order_id' => $c['b']['os']] + $base,
            ['kind' => 'orphan_open_os', 'service_order_id' => $c['a']['os']] + $base,
        ])
        ->and(DB::table('firearms')->where('id', $c['a']['firearm'])->value('open_service_order_id'))->toBe($c['b']['os']);
});

it('--dry-run não grava e devolve código diferente de zero', function () {
    ponteiroErradoConciliacao(cenarioConciliacao());

    $this->artisan('firearms:reconcile --dry-run')->assertExitCode(1);

    expect(FirearmReconciliation::count())->toBe(0);
});

it('agenda a conciliação todo dia às 12:00', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'firearms:reconcile'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 12 * * *');
});

it('acusa ponteiro para OS fechada e não acusa arma arquivada sem movimento', function () {
    $c = cenarioConciliacao();
    // A OS da arma B foi fechada (estornada) por SQL, mas o ponteiro ficou.
    DB::table('service_orders')->where('id', $c['b']['os'])->update(['status' => 'reversed']);
    DB::table('firearms')->insert(['owner_id' => DB::table('owners')->value('id'), 'type' => 'pistola', 'brand' => 'MARCA TESTE',
        'model' => 'MODELO X', 'caliber' => '9MM', 'serial_number' => 'CCC333', 'registry_system' => 'sinarm',
        'registry_number' => '000000', 'deleted_at' => now()]);

    $this->artisan('firearms:reconcile')->assertExitCode(1);

    $rec = FirearmReconciliation::sole();
    expect($rec->firearms_checked)->toBe(3)
        ->and(collect($rec->details)->pluck('kind')->all())->toBe(['pointer_to_closed_or_foreign_os'])
        ->and($rec->details[0]['firearm_id'])->toBe($c['b']['firearm']);
});
