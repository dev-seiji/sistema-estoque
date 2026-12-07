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
        Schema::create('owners', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 4);
            $table->string('document', 14);
            $table->string('name', 160);
            $table->string('responsible_name', 160)->nullable();
            $table->string('responsible_cpf', 11)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('address_street', 180)->nullable();
            $table->string('address_number', 30)->nullable();
            $table->string('address_complement', 100)->nullable();
            $table->string('address_district', 100)->nullable();
            $table->string('address_city', 100)->nullable();
            $table->char('address_state', 2)->nullable();
            $table->string('zip_code', 8)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            // NULL só para o seeder (docs/modelo-de-dados.md).
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        // O Blueprint não cria CHECK nem índice parcial no PostgreSQL.
        DB::statement("ALTER TABLE owners ADD CONSTRAINT chk_owners_document_type CHECK (document_type IN ('cpf', 'cnpj'))");
        DB::statement("ALTER TABLE owners ADD CONSTRAINT chk_owners_document CHECK ((document_type = 'cpf' AND document ~ '^[0-9]{11}$') OR (document_type = 'cnpj' AND document ~ '^[0-9]{14}$'))");
        DB::statement("ALTER TABLE owners ADD CONSTRAINT chk_owners_responsible CHECK ((document_type = 'cnpj' AND responsible_cpf IS NOT NULL AND responsible_name IS NOT NULL) OR (document_type = 'cpf' AND responsible_cpf IS NULL AND responsible_name IS NULL))");
        DB::statement("ALTER TABLE owners ADD CONSTRAINT chk_owners_responsible_cpf CHECK (responsible_cpf IS NULL OR responsible_cpf ~ '^[0-9]{11}$')");
        DB::statement('CREATE UNIQUE INDEX uq_owners_document_active ON owners (document) WHERE deleted_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('owners');
    }
};
