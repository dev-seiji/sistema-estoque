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
        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('firearm_id')->constrained('firearms')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('owners')->restrictOnDelete();
            // Sem telefone, e-mail ou endereço (LGPD).
            $table->jsonb('owner_snapshot');
            $table->jsonb('firearm_snapshot');
            $table->string('craf_number', 40);
            $table->date('craf_valid_until')->nullable();
            $table->string('transit_doc_type', 10);
            $table->string('transit_doc_number', 40);
            $table->string('transit_doc_issuer', 60);
            $table->date('transit_doc_valid_until')->nullable();
            $table->boolean('transit_doc_archived');
            $table->text('service_requested');
            $table->string('status', 10)->default('open');
            $table->timestampTz('received_at')->useCurrent();
            $table->text('service_performed')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->string('delivered_to_name', 160)->nullable();
            $table->string('delivered_to_document', 11)->nullable();
            $table->string('delivered_to_id_doc', 60)->nullable();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('return_transit_doc_number', 40)->nullable();
            $table->date('return_transit_doc_valid_until')->nullable();
            $table->timestampTz('dpa_base_entry_at')->nullable();
            $table->timestampTz('dpa_base_exit_at')->nullable();
            $table->foreignId('dpa_base_entry_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('dpa_base_exit_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('dpa_base_entry_protocol', 60)->nullable();
            $table->string('dpa_base_exit_protocol', 60)->nullable();
            $table->boolean('dpa_base_fix_pending')->default(false);
            $table->text('dpa_base_fix_notes')->nullable();
            $table->text('reference_notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        // O Blueprint não cria CHECK nem índice parcial/DESC no PostgreSQL.
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT chk_service_orders_transit_doc_type CHECK (transit_doc_type IN ('guia_pf', 'guia_eb', 'porte'))");
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT chk_service_orders_status CHECK (status IN ('open', 'delivered', 'reversed'))");
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT chk_so_delivered CHECK (status <> 'delivered' OR (delivered_at IS NOT NULL AND delivered_to_name IS NOT NULL AND delivered_to_document IS NOT NULL AND delivered_to_id_doc IS NOT NULL AND delivered_by IS NOT NULL AND service_performed IS NOT NULL))");
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT chk_so_not_delivered CHECK (status = 'delivered' OR (delivered_at IS NULL AND delivered_to_name IS NULL AND delivered_to_document IS NULL AND delivered_to_id_doc IS NULL AND delivered_by IS NULL AND service_performed IS NULL AND return_transit_doc_number IS NULL AND return_transit_doc_valid_until IS NULL AND dpa_base_exit_at IS NULL AND dpa_base_exit_by IS NULL AND dpa_base_exit_protocol IS NULL))");
        DB::statement('ALTER TABLE service_orders ADD CONSTRAINT chk_so_dates CHECK (delivered_at IS NULL OR delivered_at >= received_at)');
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT chk_so_withdrawer_cpf CHECK (delivered_to_document IS NULL OR delivered_to_document ~ '^[0-9]{11}$')");
        DB::statement("CREATE UNIQUE INDEX uq_service_orders_one_open_per_firearm ON service_orders (firearm_id) WHERE status = 'open'");
        DB::statement('CREATE INDEX idx_service_orders_owner ON service_orders (owner_id, received_at DESC)');
        DB::statement("CREATE INDEX idx_service_orders_dpa_pending ON service_orders (id) WHERE (status <> 'reversed' AND dpa_base_entry_at IS NULL) OR (status = 'delivered' AND dpa_base_exit_at IS NULL) OR dpa_base_fix_pending");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_orders');
    }
};
