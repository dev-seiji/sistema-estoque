<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('firearm_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->timestampTz('ran_at')->useCurrent();
            $table->integer('firearms_checked');
            $table->integer('discrepancies_found');
            $table->string('status', 20);
            // Só enum e ids, sem dados pessoais (docs/modelo-de-dados.md).
            $table->jsonb('details');
            // NULL = scheduler.
            $table->foreignId('triggered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE firearm_reconciliations ADD CONSTRAINT chk_firearm_reconciliations_status CHECK (status IN ('ok', 'mismatch_detected'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('firearm_reconciliations');
    }
};
