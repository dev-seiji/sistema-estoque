<?php

namespace App\Actions\Custody;

use App\Enums\MovementDirection;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Executor único do livro: grava o movimento e acerta open_service_order_id
 * (in = a arma passa a estar presente nesta OS; out = ausente).
 */
final readonly class ApplyFirearmMovement
{
    public function handle(
        Firearm $firearm,
        ServiceOrder $order,
        MovementDirection $direction,
        User $actor,
        ?FirearmMovement $reverses = null,
        ?string $reason = null,
        ?array $deliverySnapshot = null,
    ): FirearmMovement {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('ApplyFirearmMovement só pode ser chamado dentro de DB::transaction.');
        }

        $movement = FirearmMovement::create([
            'service_order_id' => $order->id,
            'firearm_id' => $firearm->id,
            'direction' => $direction,
            'is_reversal' => $reverses !== null,
            'reverses_movement_id' => $reverses?->id,
            'reversal_reason' => $reason,
            'delivery_snapshot' => $deliverySnapshot,
            'occurred_at' => now(),
            'created_by' => $actor->id,
        ]);

        $firearm->open_service_order_id = $direction === MovementDirection::In ? $order->id : null;
        $firearm->updated_by = $actor->id;
        $firearm->save();

        return $movement;
    }
}
