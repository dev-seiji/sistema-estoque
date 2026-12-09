<?php

use App\Exceptions\ImmutableRecordException;
use App\Models\FirearmMovement;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Roda o SQL num savepoint (o erro do PostgreSQL não aborta a transação do RefreshDatabase)
// e confere o SQLSTATE e a regra que barrou, para um erro qualquer não passar como acerto.
function falhaNoBancoFase1(callable $sql, string $sqlstate, string $regra): void
{
    try {
        DB::transaction($sql);
    } catch (QueryException $e) {
        expect($e->getCode())->toBe($sqlstate)
            ->and($e->getMessage())->toContain($regra);

        return;
    }

    test()->fail("o banco aceitou o que a regra {$regra} deveria barrar");
}

function osAbertaFase1(array $c, string $code): int
{
    return DB::table('service_orders')->insertGetId([
        'code' => $code,
        'firearm_id' => $c['firearm'],
        'owner_id' => $c['owner'],
        'owner_snapshot' => json_encode(['document_type' => 'cpf', 'document' => '52998224725', 'name' => 'Fulano de Teste',
            'responsible_name' => null, 'responsible_cpf' => null]),
        'firearm_snapshot' => json_encode(['type' => 'pistola', 'brand' => 'MARCA TESTE', 'model' => 'MODELO X', 'caliber' => '9MM',
            'serial_number' => 'ABC123', 'registry_system' => 'sinarm', 'registry_number' => '000000']),
        'craf_number' => 'CRAF-TESTE',
        'transit_doc_type' => 'guia_pf',
        'transit_doc_number' => 'GUIA-TESTE',
        'transit_doc_issuer' => 'PF',
        'transit_doc_archived' => true,
        'service_requested' => 'Limpeza de teste',
        'status' => 'open',
        'received_at' => now(),
        'created_by' => $c['user'],
    ]);
}

// Cenário mínimo: usuário, dono CPF, arma, OS aberta e o movimento 'in'.
function cenarioFase1(): array
{
    $c['user'] = DB::table('users')->insertGetId([
        'name' => 'Usuário Teste', 'email' => 'teste@example.test', 'password' => 'x',
    ]);
    $c['owner'] = DB::table('owners')->insertGetId([
        'document_type' => 'cpf', 'document' => '52998224725', 'name' => 'Fulano de Teste',
    ]);
    $c['firearm'] = DB::table('firearms')->insertGetId([
        'owner_id' => $c['owner'], 'type' => 'pistola', 'brand' => 'MARCA TESTE', 'model' => 'MODELO X',
        'caliber' => '9MM', 'serial_number' => 'ABC123', 'registry_system' => 'sinarm', 'registry_number' => '000000',
    ]);
    $c['os'] = osAbertaFase1($c, 'OS-2026-000001');
    $c['in'] = DB::table('firearm_movements')->insertGetId([
        'service_order_id' => $c['os'], 'firearm_id' => $c['firearm'], 'direction' => 'in',
        'occurred_at' => now(), 'created_by' => $c['user'],
    ]);

    return $c;
}

function movimentoFase1(array $c, array $campos): int
{
    return DB::table('firearm_movements')->insertGetId($campos + [
        'service_order_id' => $c['os'], 'firearm_id' => $c['firearm'], 'occurred_at' => now(), 'created_by' => $c['user'],
    ]);
}

describe('livro de movimentos', function () {
    it('barra update pelo Eloquent', function () {
        $c = cenarioFase1();

        expect(fn () => FirearmMovement::findOrFail($c['in'])->update(['occurred_at' => now()->addDay()]))
            ->toThrow(ImmutableRecordException::class);
    });

    it('barra delete pelo Eloquent', function () {
        $c = cenarioFase1();

        expect(fn () => FirearmMovement::findOrFail($c['in'])->delete())->toThrow(ImmutableRecordException::class)
            ->and(FirearmMovement::whereKey($c['in'])->exists())->toBeTrue();
    });

    it('aceita um só estorno por movimento', function () {
        $c = cenarioFase1();
        $estorno = ['is_reversal' => true, 'reverses_movement_id' => $c['in'], 'reversal_reason' => 'Lançamento feito por engano', 'direction' => 'out'];

        movimentoFase1($c, $estorno);

        falhaNoBancoFase1(fn () => movimentoFase1($c, $estorno), '23505', 'uq_firearm_movements_single_reversal');
    });

    it('barra update e delete por SQL direto', function () {
        $c = cenarioFase1();

        falhaNoBancoFase1(fn () => DB::table('firearm_movements')->where('id', $c['in'])->update(['direction' => 'out']), 'P0001', 'imutável');
        falhaNoBancoFase1(fn () => DB::table('firearm_movements')->where('id', $c['in'])->delete(), 'P0001', 'imutável');

        expect(DB::table('firearm_movements')->where('id', $c['in'])->value('direction'))->toBe('in');
    });

    it('barra estorno com a mesma direction do movimento estornado', function () {
        $c = cenarioFase1();
        $estorno = ['is_reversal' => true, 'reverses_movement_id' => $c['in'], 'reversal_reason' => 'Lançamento feito por engano'];

        falhaNoBancoFase1(fn () => movimentoFase1($c, $estorno + ['direction' => 'in']), 'P0001', 'mesma direção');

        // Controle: o estorno correto ('out' de um 'in') passa.
        expect(movimentoFase1($c, $estorno + ['direction' => 'out']))->toBeInt();
    });

    it('barra saída normal sem delivery_snapshot', function () {
        $c = cenarioFase1();

        falhaNoBancoFase1(fn () => movimentoFase1($c, ['direction' => 'out']), '23514', 'chk_mov_delivery_snapshot');

        expect(movimentoFase1($c, ['direction' => 'out', 'delivery_snapshot' => json_encode(['delivered_to_name' => 'Fulano de Teste'])]))
            ->toBeInt();
    });
});

describe('dono', function () {
    it('barra CNPJ sem responsável', function () {
        falhaNoBancoFase1(fn () => DB::table('owners')->insert([
            'document_type' => 'cnpj', 'document' => '11222333000181', 'name' => 'Empresa Teste Ltda',
        ]), '23514', 'chk_owners_responsible');
    });

    it('barra CPF com 10 dígitos', function () {
        falhaNoBancoFase1(fn () => DB::table('owners')->insert([
            'document_type' => 'cpf', 'document' => '5299822472', 'name' => 'Fulano de Teste',
        ]), '23514', 'chk_owners_document');
    });
});

it('barra duas OS abertas para a mesma arma', function () {
    $c = cenarioFase1();

    falhaNoBancoFase1(fn () => osAbertaFase1($c, 'OS-2026-000002'), '23505', 'uq_service_orders_one_open_per_firearm');
});
