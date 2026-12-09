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
        Schema::create('firearms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('owners')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('brand', 60);
            $table->string('model', 60);
            $table->string('caliber', 30);
            $table->string('serial_number', 40);
            $table->string('registry_system', 6);
            $table->string('registry_number', 40);
            // FK circular: a migration 11 adiciona a FK para service_orders.
            $table->unsignedBigInteger('open_service_order_id')->nullable();
            // NULL só para o seeder (docs/modelo-de-dados.md).
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        // O Blueprint não cria CHECK nem índice parcial no PostgreSQL.
        DB::statement("ALTER TABLE firearms ADD CONSTRAINT chk_firearms_type CHECK (type IN ('pistola', 'revolver', 'espingarda', 'carabina', 'fuzil', 'outra'))");
        DB::statement("ALTER TABLE firearms ADD CONSTRAINT chk_firearms_brand CHECK (brand = upper(btrim(brand)) AND brand <> '')");
        DB::statement("ALTER TABLE firearms ADD CONSTRAINT chk_firearms_serial_number CHECK (serial_number ~ '^[A-Z0-9./-]+$')");
        DB::statement("ALTER TABLE firearms ADD CONSTRAINT chk_firearms_registry_system CHECK (registry_system IN ('sinarm', 'sigma'))");
        DB::statement('ALTER TABLE firearms ADD CONSTRAINT chk_firearms_trashed_absent CHECK (deleted_at IS NULL OR open_service_order_id IS NULL)');
        DB::statement('CREATE UNIQUE INDEX uq_firearms_brand_serial_active ON firearms (brand, serial_number) WHERE deleted_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('firearms');
    }
};
