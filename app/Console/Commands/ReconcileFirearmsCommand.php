<?php

namespace App\Console\Commands;

use App\Actions\Custody\ReconcileFirearmsAction;
use Illuminate\Console\Command;

class ReconcileFirearmsCommand extends Command
{
    protected $signature = 'firearms:reconcile
        {--dry-run : Só confere, não grava em firearm_reconciliations}
        {--database= : Outro banco no mesmo servidor (ex.: teste de restauração)}';

    protected $description = 'Confere open_service_order_id contra o livro de movimentos e as OS abertas';

    public function handle(ReconcileFirearmsAction $action): int
    {
        $connection = null;

        if ($database = $this->option('database')) {
            // Montada em tempo de execução: vale mesmo com config:cache. O url nulo impede o DB_URL de vencer o --database.
            $connection = 'reconcile_target';
            config(["database.connections.{$connection}" => ['database' => $database, 'url' => null] + config('database.connections.pgsql')]);
        }

        $result = $action->execute(dryRun: (bool) $this->option('dry-run'), connection: $connection);

        $this->info("Armas conferidas: {$result->firearmsChecked}. Divergências: ".count($result->discrepancies).'.');

        if (! $result->hasDiscrepancies()) {
            return self::SUCCESS;
        }

        $this->table(
            ['kind', 'firearm_id', 'service_order_id', 'expected_open_service_order_id', 'actual_open_service_order_id'],
            $result->discrepancies,
        );

        return self::FAILURE;
    }
}
