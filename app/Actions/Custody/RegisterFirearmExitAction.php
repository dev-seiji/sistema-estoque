<?php

namespace App\Actions\Custody;

use App\DTOs\RegisterFirearmExitData;
use App\Enums\MovementDirection;
use App\Enums\OwnerDocumentType;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\FirearmNotPresentException;
use App\Exceptions\WithdrawerNotOwnerException;
use App\Models\Firearm;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\Documents;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Saída (entrega) da arma ao dono (decisoes-arquitetura.md 3.3). */
final readonly class RegisterFirearmExitAction
{
    public function __construct(private ApplyFirearmMovement $applyMovement) {}

    /** @throws FirearmNotPresentException|WithdrawerNotOwnerException */
    public function execute(ServiceOrder $order, RegisterFirearmExitData $data, User $actor): ServiceOrder
    {
        $cpf = Documents::digits($data->deliveredToDocument);
        $returnDocNumber = trim((string) $data->returnTransitDocNumber);
        $returnDocNumber = $returnDocNumber === '' ? null : $returnDocNumber;

        $errors = [];
        foreach ([
            'service_performed' => [$data->servicePerformed, 'Informe o serviço realizado.'],
            'delivered_to_name' => [$data->deliveredToName, 'Informe o nome de quem retira.'],
            'delivered_to_id_doc' => [$data->deliveredToIdDoc, 'Informe o documento de identidade de quem retira.'],
        ] as $field => [$value, $message]) {
            if (trim($value) === '') {
                $errors[$field] = $message;
            }
        }
        if (! preg_match('/^[\d.\-\s]+$/', $data->deliveredToDocument) || ! Documents::isValidCpf($cpf)) {
            $errors['delivered_to_document'] = 'CPF de quem retira inválido.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // v1: só o dono retira; compara com o snapshot da OS, não com o cadastro atual.
        $snapshot = $order->owner_snapshot;
        $ownerCpf = $snapshot['document_type'] === OwnerDocumentType::Cpf->value
            ? $snapshot['document']
            : $snapshot['responsible_cpf'];
        if ($cpf !== $ownerCpf) {
            throw new WithdrawerNotOwnerException;
        }

        return DB::transaction(function () use ($order, $data, $actor, $cpf, $returnDocNumber) {
            // Ordem de locks: arma, depois OS (seção 3.1).
            $firearm = Firearm::whereKey($order->firearm_id)->lockForUpdate()->first();
            $locked = ServiceOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($firearm === null || (int) $firearm->open_service_order_id !== $locked->id) {
                throw new FirearmNotPresentException;
            }

            $delivery = [
                'service_performed' => trim($data->servicePerformed),
                'delivered_to_name' => trim($data->deliveredToName),
                'delivered_to_document' => $cpf,
                'delivered_to_id_doc' => trim($data->deliveredToIdDoc),
                'delivered_by' => $actor->id,
                'return_transit_doc_number' => $returnDocNumber,
                'return_transit_doc_valid_until' => $data->returnTransitDocValidUntil?->toDateString(),
            ];

            $locked->fill($delivery);
            $locked->status = ServiceOrderStatus::Delivered;
            $locked->delivered_at = now();
            $locked->save();

            $movement = $this->applyMovement->handle($firearm, $locked, MovementDirection::Out, $actor, deliverySnapshot: $delivery);

            activity()
                ->causedBy($actor)
                ->performedOn($locked)
                ->event('custody.exit')
                ->withProperties(['service_order_id' => $locked->id, 'code' => $locked->code, 'movement_id' => $movement->id])
                ->log('Saída registrada');

            return $locked;
        }, attempts: 3);
    }
}
