<?php

namespace App\Actions\Custody;

use App\Enums\MovementDirection;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Exceptions\FirearmAlreadyPresentException;
use App\Exceptions\ReversalNotAllowedException;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Estorno do último movimento da arma (decisoes-arquitetura.md 3.4). Devolve o movimento de estorno. */
final readonly class ReverseFirearmMovementAction
{
    public function __construct(private ApplyFirearmMovement $applyMovement) {}

    /** @throws ReversalNotAllowedException|FirearmAlreadyPresentException */
    public function execute(FirearmMovement $movement, string $reason, User $actor): FirearmMovement
    {
        $reason = trim($reason);

        if (! $actor->hasRole(UserRole::Admin->value)) {
            throw new ReversalNotAllowedException('Só o administrador pode estornar movimentos.');
        }
        if (mb_strlen($reason) < 10) {
            throw new ReversalNotAllowedException('O motivo do estorno precisa ter pelo menos 10 caracteres.');
        }
        if ($movement->is_reversal) {
            throw new ReversalNotAllowedException('Não é possível estornar um estorno.');
        }

        try {
            return DB::transaction(function () use ($movement, $reason, $actor) {
                // Ordem de locks: arma, depois OS (seção 3.1).
                $firearm = Firearm::withTrashed()->whereKey($movement->firearm_id)->lockForUpdate()->firstOrFail();
                $order = ServiceOrder::whereKey($movement->service_order_id)->lockForUpdate()->firstOrFail();

                if (FirearmMovement::where('reverses_movement_id', $movement->id)->exists()) {
                    throw new ReversalNotAllowedException('Este movimento já foi estornado.');
                }
                $lastId = (int) FirearmMovement::where('firearm_id', $firearm->id)->max('id');
                if ($lastId !== $movement->id) {
                    throw new ReversalNotAllowedException('Só é possível estornar o último movimento da arma.');
                }

                if ($movement->direction === MovementDirection::In) {
                    if ((int) $firearm->open_service_order_id !== $order->id) {
                        throw new ReversalNotAllowedException('A OS desta entrada não é mais a OS aberta da arma.');
                    }

                    $order->status = ServiceOrderStatus::Reversed;
                    if ($order->dpa_base_entry_at !== null) {
                        $order->dpa_base_fix_pending = true;
                    }
                    $order->save();

                    // A entrada estornada pode ter trocado o dono por engano: a ficha volta ao dono da passagem anterior (revisão final do QA).
                    $donoAnterior = ServiceOrder::where('firearm_id', $firearm->id)->where('status', '!=', ServiceOrderStatus::Reversed)->latest('id')->value('owner_id');
                    if ($donoAnterior !== null) {
                        $firearm->owner_id = $donoAnterior;
                    }

                    $reversal = $this->applyMovement->handle($firearm, $order, MovementDirection::Out, $actor, $movement, $reason);
                } else {
                    // FOR SHARE: serializa com o arquivamento do dono, que faz UPDATE na mesma linha (revisão do QA).
                    $owner = Owner::withTrashed()->whereKey($order->owner_id)->sharedLock()->first();
                    if ($firearm->trashed() || $owner->trashed()) {
                        throw new ReversalNotAllowedException('A arma ou o proprietário está arquivado: restaure o cadastro antes de estornar a saída.');
                    }

                    if ($order->dpa_base_exit_at !== null) {
                        $note = sprintf(
                            'Saída estornada em %s. Estava lançada no DPA-BASE em %s, protocolo %s.',
                            now()->format('d/m/Y H:i'),
                            $order->dpa_base_exit_at->format('d/m/Y H:i'),
                            $order->dpa_base_exit_protocol ?? 'não informado',
                        );
                        $order->dpa_base_fix_notes = $order->dpa_base_fix_notes === null ? $note : $order->dpa_base_fix_notes."\n".$note;
                        $order->dpa_base_fix_pending = true;
                    }

                    // Os dados da entrega continuam no delivery_snapshot do movimento original (imutável).
                    $order->fill([
                        'status' => ServiceOrderStatus::Open,
                        'service_performed' => null,
                        'delivered_at' => null,
                        'delivered_to_name' => null,
                        'delivered_to_document' => null,
                        'delivered_to_id_doc' => null,
                        'delivered_by' => null,
                        'return_transit_doc_number' => null,
                        'return_transit_doc_valid_until' => null,
                        'dpa_base_exit_at' => null,
                        'dpa_base_exit_by' => null,
                        'dpa_base_exit_protocol' => null,
                    ])->save();

                    $reversal = $this->applyMovement->handle($firearm, $order, MovementDirection::In, $actor, $movement, $reason);
                }

                activity()
                    ->causedBy($actor)
                    ->performedOn($order)
                    ->event('custody.reversal')
                    ->withProperties(['service_order_id' => $order->id, 'code' => $order->code, 'movement_id' => $reversal->id])
                    ->log('Movimento estornado');

                return $reversal;
            }, attempts: 3);
        } catch (QueryException $e) {
            // Reabrir a OS bateu em uq_service_orders_one_open_per_firearm (F2-006: fora da transação).
            if ($e->getCode() === '23505') {
                throw new FirearmAlreadyPresentException;
            }

            throw $e;
        }
    }
}
