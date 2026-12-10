<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// QA A1 no banco: série só com "-", "." ou "/" equivale a série ausente (D20). Os CHECKs são a última defesa
// (docs/modelo-de-dados.md). Sem NOT VALID: se houver linha antiga inválida, a migration falha inteira e nada muda.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE firearms DROP CONSTRAINT chk_firearms_serial_number');
        DB::statement("ALTER TABLE firearms ADD CONSTRAINT chk_firearms_serial_number CHECK (serial_number ~ '^[A-Z0-9./-]+$' AND serial_number ~ '[A-Z0-9]')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE firearms DROP CONSTRAINT chk_firearms_serial_number');
        DB::statement("ALTER TABLE firearms ADD CONSTRAINT chk_firearms_serial_number CHECK (serial_number ~ '^[A-Z0-9./-]+$')");
    }
};
