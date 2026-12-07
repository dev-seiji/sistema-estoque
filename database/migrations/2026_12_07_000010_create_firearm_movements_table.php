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
        // Livro de entrada e saída da PF: imutável, sem updated_*.
        Schema::create('firearm_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained('service_orders')->restrictOnDelete();
            $table->foreignId('firearm_id')->constrained('firearms')->restrictOnDelete();
            $table->string('direction', 3);
            $table->boolean('is_reversal')->default(false);
            $table->foreignId('reverses_movement_id')->nullable()->constrained('firearm_movements')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->jsonb('delivery_snapshot')->nullable();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->nullable()->useCurrent();
            $table->index(['occurred_at', 'id'], 'idx_firearm_movements_occurred');
        });

        // O Blueprint não cria CHECK, índice parcial/DESC nem trigger no PostgreSQL.
        DB::statement("ALTER TABLE firearm_movements ADD CONSTRAINT chk_firearm_movements_direction CHECK (direction IN ('in', 'out'))");
        DB::statement('ALTER TABLE firearm_movements ADD CONSTRAINT chk_mov_reversal_fields CHECK ((is_reversal AND reverses_movement_id IS NOT NULL AND reverses_movement_id <> id AND reversal_reason IS NOT NULL AND length(btrim(reversal_reason)) >= 10) OR (NOT is_reversal AND reverses_movement_id IS NULL AND reversal_reason IS NULL))');
        DB::statement("ALTER TABLE firearm_movements ADD CONSTRAINT chk_mov_delivery_snapshot CHECK ((direction = 'out' AND NOT is_reversal) = (delivery_snapshot IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX uq_firearm_movements_single_reversal ON firearm_movements (reverses_movement_id) WHERE reverses_movement_id IS NOT NULL');
        DB::statement('CREATE INDEX idx_firearm_movements_firearm ON firearm_movements (firearm_id, id DESC)');

        // OR REPLACE: o migrate:fresh apaga as tabelas, mas não as funções.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION firearm_movements_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'firearm_movements é imutável' USING ERRCODE = 'P0001';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_firearm_movements_immutable
                BEFORE UPDATE OR DELETE ON firearm_movements
                FOR EACH ROW EXECUTE FUNCTION firearm_movements_immutable();

            CREATE OR REPLACE FUNCTION firearm_movements_reversal_target() RETURNS trigger AS $$
            DECLARE
                target firearm_movements%ROWTYPE;
            BEGIN
                IF NOT NEW.is_reversal THEN
                    RETURN NEW;
                END IF;

                SELECT * INTO target FROM firearm_movements WHERE id = NEW.reverses_movement_id;

                IF NOT FOUND THEN
                    RAISE EXCEPTION 'estorno aponta para movimento inexistente (%)', NEW.reverses_movement_id USING ERRCODE = 'P0001';
                END IF;

                IF target.is_reversal THEN
                    RAISE EXCEPTION 'não é permitido estornar um estorno (%)', target.id USING ERRCODE = 'P0001';
                END IF;

                IF target.firearm_id <> NEW.firearm_id OR target.service_order_id <> NEW.service_order_id THEN
                    RAISE EXCEPTION 'estorno com arma ou OS diferente do movimento %', target.id USING ERRCODE = 'P0001';
                END IF;

                IF target.direction = NEW.direction THEN
                    RAISE EXCEPTION 'estorno com a mesma direção do movimento %', target.id USING ERRCODE = 'P0001';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_firearm_movements_reversal_target
                BEFORE INSERT ON firearm_movements
                FOR EACH ROW EXECUTE FUNCTION firearm_movements_reversal_target();
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_firearm_movements_reversal_target ON firearm_movements;
            DROP TRIGGER IF EXISTS trg_firearm_movements_immutable ON firearm_movements;
            DROP FUNCTION IF EXISTS firearm_movements_reversal_target();
            DROP FUNCTION IF EXISTS firearm_movements_immutable();
            SQL);

        Schema::dropIfExists('firearm_movements');
    }
};
