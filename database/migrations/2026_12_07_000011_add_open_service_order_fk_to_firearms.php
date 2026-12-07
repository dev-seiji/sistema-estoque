<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Fecha a FK circular firearms <-> service_orders (docs/modelo-de-dados.md).
        Schema::table('firearms', function (Blueprint $table) {
            $table->foreign('open_service_order_id')->references('id')->on('service_orders')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('firearms', function (Blueprint $table) {
            $table->dropForeign(['open_service_order_id']);
        });
    }
};
