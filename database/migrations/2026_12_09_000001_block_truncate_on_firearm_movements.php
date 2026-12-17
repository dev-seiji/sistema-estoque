<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// QA A3: o trigger de linha não pega TRUNCATE; o livro é imutável "até para SQL direto" (decisoes-arquitetura.md 3.4).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE TRIGGER trg_firearm_movements_no_truncate BEFORE TRUNCATE ON firearm_movements FOR EACH STATEMENT EXECUTE FUNCTION firearm_movements_immutable()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS trg_firearm_movements_no_truncate ON firearm_movements');
    }
};
