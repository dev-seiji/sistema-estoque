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

    $existentes = collect(DB::select("SELECT conname FROM pg_constraint WHERE contype = 'c' AND connamespace = current_schema()::regnamespace"))->pluck('conname');

    expect($existentes)->toContain(...$nomes);
});

it('cria os índices parciais', function () {
    $nomes = ['uq_users_email_active', 'uq_owners_document_active', 'uq_firearms_brand_serial_active',
        'uq_service_orders_one_open_per_firearm', 'uq_firearm_movements_single_reversal', 'idx_service_orders_dpa_pending'];

    $indices = collect(DB::select('SELECT indexname, indexdef FROM pg_indexes WHERE schemaname = current_schema()'))->pluck('indexdef', 'indexname');

    foreach ($nomes as $nome) {
        expect($indices)->toHaveKey($nome)
            ->and($indices[$nome])->toContain('WHERE');
    }
});

it('cria os triggers do livro (o de TRUNCATE veio no QA)', function () {
    $triggers = collect(DB::select(
        "SELECT tgname FROM pg_trigger WHERE tgrelid = 'firearm_movements'::regclass AND NOT tgisinternal"
    ))->pluck('tgname');

    expect($triggers)->toContain('trg_firearm_movements_immutable', 'trg_firearm_movements_reversal_target', 'trg_firearm_movements_no_truncate');
});

it('usa ON DELETE RESTRICT em todas as FKs, inclusive as dos pacotes', function () {
    $fks = DB::select(
        "SELECT conrelid::regclass::text AS tabela, confrelid::regclass::text AS alvo, conname, confdeltype
           FROM pg_constraint
          WHERE contype = 'f' AND connamespace = current_schema()::regnamespace"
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
          WHERE table_schema = current_schema() AND table_name = 'activity_log' AND column_name IN ('properties', 'attribute_changes')"
    ))->pluck('data_type', 'column_name');

    expect($tipos->all())->toEqual(['properties' => 'jsonb', 'attribute_changes' => 'jsonb']);
});

it('grava os snapshots e os detalhes da conciliação em JSONB', function () {
    $colunas = ['service_orders.owner_snapshot', 'service_orders.firearm_snapshot',
        'firearm_movements.delivery_snapshot', 'firearm_reconciliations.details'];

    foreach ($colunas as $coluna) {
        [$tabela, $nome] = explode('.', $coluna);
        expect(DB::scalar('SELECT data_type FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?', [$tabela, $nome]))
            ->toBe('jsonb', $coluna);
    }
});

it('usa TIMESTAMPTZ em todas as datas e horas', function () {
    $semFuso = collect(DB::select(
        "SELECT table_name || '.' || column_name AS coluna FROM information_schema.columns
          WHERE table_schema = current_schema() AND data_type = 'timestamp without time zone'"
    ))->pluck('coluna');

    expect($semFuso->all())->toBe([]);
});

it('troca o UNIQUE de e-mail pelo índice parcial', function () {
    expect(DB::scalar("SELECT count(*) FROM pg_indexes WHERE schemaname = current_schema() AND indexname = 'users_email_unique'"))->toBe(0);
});

it('cria todos os CHECKs do modelo de dados', function () {
    $nomes = ['chk_owners_document_type', 'chk_owners_document', 'chk_owners_responsible', 'chk_owners_responsible_cpf',
        'chk_firearms_type', 'chk_firearms_brand', 'chk_firearms_serial_number', 'chk_firearms_registry_system',
        'chk_document_sequences_prefix', 'chk_service_orders_transit_doc_type', 'chk_service_orders_status',
        'chk_firearm_movements_direction', 'chk_firearm_reconciliations_status'];

    expect(collect(DB::select("SELECT conname FROM pg_constraint WHERE contype = 'c' AND connamespace = current_schema()::regnamespace"))->pluck('conname'))
        ->toContain(...$nomes);
});

it('cria os índices não parciais do livro e da OS', function () {
    expect(collect(DB::select('SELECT indexname FROM pg_indexes WHERE schemaname = current_schema()'))->pluck('indexname'))
        ->toContain('idx_service_orders_owner', 'idx_firearm_movements_firearm', 'idx_firearm_movements_occurred');
});
