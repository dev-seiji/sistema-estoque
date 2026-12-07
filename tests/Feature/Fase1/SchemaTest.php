<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

const TABELAS_DE_DOMINIO = ['users', 'owners', 'firearms', 'service_orders', 'firearm_movements', 'firearm_reconciliations'];

it('cria as tabelas da Fase 1', function () {
    foreach ([...TABELAS_DE_DOMINIO, 'document_sequences', 'roles', 'activity_log'] as $tabela) {
        expect(Schema::hasTable($tabela))->toBeTrue("falta a tabela {$tabela}");
    }
});

it('cria os CHECKs nomeados', function () {
    $nomes = ['chk_so_delivered', 'chk_so_not_delivered', 'chk_so_dates', 'chk_so_withdrawer_cpf',
        'chk_mov_reversal_fields', 'chk_mov_delivery_snapshot', 'chk_firearms_trashed_absent'];

    $existentes = collect(DB::select("SELECT conname FROM pg_constraint WHERE contype = 'c'"))->pluck('conname');

    expect($existentes)->toContain(...$nomes);
});

it('cria os índices parciais', function () {
    $nomes = ['uq_users_email_active', 'uq_owners_document_active', 'uq_firearms_brand_serial_active',
        'uq_service_orders_one_open_per_firearm', 'uq_firearm_movements_single_reversal', 'idx_service_orders_dpa_pending'];

    $indices = collect(DB::select('SELECT indexname, indexdef FROM pg_indexes'))->pluck('indexdef', 'indexname');

    foreach ($nomes as $nome) {
        expect($indices)->toHaveKey($nome)
            ->and($indices[$nome])->toContain('WHERE');
    }
});

it('cria os 2 triggers do livro', function () {
    $triggers = collect(DB::select(
        "SELECT tgname FROM pg_trigger WHERE tgrelid = 'firearm_movements'::regclass AND NOT tgisinternal"
    ))->pluck('tgname');

    expect($triggers)->toContain('trg_firearm_movements_immutable', 'trg_firearm_movements_reversal_target');
});

it('usa ON DELETE RESTRICT em todas as FKs do domínio', function () {
    $fks = DB::select(
        "SELECT conrelid::regclass::text AS tabela, confrelid::regclass::text AS alvo, conname, confdeltype
           FROM pg_constraint
          WHERE contype = 'f' AND conrelid::regclass::text IN (".implode(',', array_fill(0, count(TABELAS_DE_DOMINIO), '?')).')',
        TABELAS_DE_DOMINIO
    );

    expect($fks)->not->toBeEmpty();

    foreach ($fks as $fk) {
        expect($fk->confdeltype)->toBe('r', "{$fk->tabela}.{$fk->conname} não é RESTRICT");
    }

    // A FK circular da migration 11 precisa existir.
    expect(collect($fks)->contains(fn ($fk) => $fk->tabela === 'firearms' && $fk->alvo === 'service_orders'))->toBeTrue();
});

it('grava properties e attribute_changes do activity_log em JSONB', function () {
    $tipos = collect(DB::select(
        "SELECT column_name, data_type FROM information_schema.columns
          WHERE table_name = 'activity_log' AND column_name IN ('properties', 'attribute_changes')"
    ))->pluck('data_type', 'column_name');

    expect($tipos->all())->toEqual(['properties' => 'jsonb', 'attribute_changes' => 'jsonb']);
});
