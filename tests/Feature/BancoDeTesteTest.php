<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Fase 0: os testes precisam rodar no PostgreSQL real, no banco estoque_test, nunca no banco da aplicação.
it('roda os testes no PostgreSQL, no banco estoque_test', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('estoque_test');
});
