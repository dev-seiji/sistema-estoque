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
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->string('prefix', 10);
            $table->smallInteger('year');
            $table->bigInteger('last_number')->default(0);
            $table->timestampTz('updated_at')->nullable();
            $table->primary(['prefix', 'year']);
        });

        DB::statement("ALTER TABLE document_sequences ADD CONSTRAINT chk_document_sequences_prefix CHECK (prefix IN ('OS'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
