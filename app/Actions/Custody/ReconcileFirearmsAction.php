<?php

namespace App\Actions\Custody;

use App\DTOs\FirearmReconciliationResult;
use App\Models\Firearm;
use App\Models\FirearmReconciliation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Conciliação diária (decisoes-arquitetura.md 3.5): só aponta divergências, nunca corrige. */
final readonly class ReconcileFirearmsAction
{
    public function execute(?User $triggeredBy = null, bool $dryRun = false, ?string $connection = null): FirearmReconciliationResult
    {
        // Último movimento (maior id) de cada arma.
        $lastMovements = DB::connection($connection)->table('firearm_movements')
            ->selectRaw('DISTINCT ON (firearm_id) firearm_id, direction, service_order_id')
            ->orderBy('firearm_id')
            ->orderByDesc('id');

        // Uma consulta só: o PostgreSQL lê tudo no mesmo snapshot, sem falso alarme por uma entrada simultânea.
        $rows = Firearm::on($connection)->withTrashed()
            ->leftJoinSub($lastMovements, 'lm', 'lm.firearm_id', '=', 'firearms.id')
            ->leftJoin('service_orders as pointed', 'pointed.id', '=', 'firearms.open_service_order_id')
            ->leftJoin('service_orders as open_os', fn ($join) => $join->on('open_os.firearm_id', '=', 'firearms.id')
                ->where('open_os.status', 'open'))
            ->orderBy('firearms.id')
            ->select([
                'firearms.id',
                'firearms.open_service_order_id as actual',
                'lm.direction as last_direction',
                'lm.service_order_id as last_order_id',
                'pointed.status as pointed_status',
                'pointed.firearm_id as pointed_firearm_id',
                'open_os.id as open_order_id',
            ])
            ->toBase()
            ->get();

        $discrepancies = [];

        foreach ($rows as $row) {
            $expected = $row->last_direction === 'in' ? $row->last_order_id : null;
            $add = function (string $kind, ?int $orderId) use (&$discrepancies, $row, $expected) {
                $discrepancies[] = [
                    'kind' => $kind,
                    'firearm_id' => $row->id,
                    'service_order_id' => $orderId,
                    'expected_open_service_order_id' => $expected,
                    'actual_open_service_order_id' => $row->actual,
                ];
            };

            if ($row->actual !== $expected) {
                $add('ledger_mismatch', $row->last_order_id);
            }

            if ($row->actual !== null && ($row->pointed_status !== 'open' || $row->pointed_firearm_id !== $row->id)) {
                $add('pointer_to_closed_or_foreign_os', $row->actual);
            }

            // O índice uq_service_orders_one_open_per_firearm garante no máximo uma OS aberta por arma.
            if ($row->open_order_id !== null && $row->open_order_id !== $row->actual) {
                $add('orphan_open_os', $row->open_order_id);
            }
        }

        $result = new FirearmReconciliationResult($rows->count(), $discrepancies);

        if (! $dryRun) {
            FirearmReconciliation::on($connection)->create([
                'firearms_checked' => $result->firearmsChecked,
                'discrepancies_found' => count($result->discrepancies),
                'status' => $result->status(),
                'details' => $result->discrepancies,
                'triggered_by' => $triggeredBy?->id,
            ]);
        }

        return $result;
    }
}
