<?php

namespace App\Actions\Custody;

use App\DTOs\RegisterFirearmEntryData;
use App\Enums\MovementDirection;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\FirearmAlreadyPresentException;
use App\Models\Firearm;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\Documents;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Entrada da arma na oficina (decisoes-arquitetura.md 3.2). */
final readonly class RegisterFirearmEntryAction
{
    public function __construct(
        private ApplyFirearmMovement $applyMovement,
        private SequenceGenerator $sequence,
    ) {}

    /** @throws FirearmAlreadyPresentException */
    public function execute(RegisterFirearmEntryData $data, User $actor): ServiceOrder
    {
        $brand = Documents::normalizeBrand($data->brand);
        $serial = Documents::normalizeSerial($data->serialNumber);
        $owner = $this->validate($data, $brand, $serial);

        try {
            return DB::transaction(function () use ($data, $actor, $owner, $brand, $serial) {
                // withTrashed: arma arquivada não ganha segunda ficha (DECISOES.md D13).
                $firearm = Firearm::withTrashed()
                    ->where('brand', $brand)
                    ->where('serial_number', $serial)
                    ->orderByDesc('deleted_at') // NULL primeiro no PostgreSQL: a ficha ativa ganha da arquivada (QA A2).
                    ->lockForUpdate()
                    ->first();

                // Arma nova: a linha inserida já fica travada para as outras transações até o commit.
                $firearm ??= Firearm::create([
                    'owner_id' => $owner->id,
                    'type' => $data->type,
                    'brand' => $brand,
                    'model' => trim($data->model),
                    'caliber' => trim($data->caliber),
                    'serial_number' => $serial,
                    'registry_system' => $data->registrySystem,
                    'registry_number' => trim($data->registryNumber),
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                if ($firearm->trashed()) {
                    throw ValidationException::withMessages([
                        'serial_number' => 'Esta arma tem o cadastro arquivado. Peça ao administrador para restaurar o cadastro antes da entrada.',
                    ]);
                }

                if ($firearm->open_service_order_id !== null) {
                    throw new FirearmAlreadyPresentException;
                }

                // Confere o dono de novo, travado: pode ter sido arquivado depois do validate() (QA A4).
                // FOR SHARE: barra o arquivamento (UPDATE) sem conflitar com o FOR KEY SHARE que a FK de firearms
                // já pôs no dono, nem com outra entrada do mesmo dono; FOR UPDATE aqui dava deadlock (revisão do QA).
                $owner = Owner::whereKey($owner->id)->sharedLock()->first();
                if ($owner === null || ! $owner->is_active) {
                    throw ValidationException::withMessages([
                        'owner_id' => 'O proprietário precisa estar cadastrado, ativo e não arquivado.',
                    ]);
                }

                if ((int) $firearm->owner_id !== $owner->id) {
                    $firearm->owner_id = $owner->id;
                    $firearm->updated_by = $actor->id;
                    $firearm->save();
                }

                $order = ServiceOrder::create([
                    'code' => $this->sequence->next(),
                    'firearm_id' => $firearm->id,
                    'owner_id' => $owner->id,
                    'owner_snapshot' => $owner->only(['document_type', 'document', 'name', 'responsible_name', 'responsible_cpf']),
                    'firearm_snapshot' => $firearm->only(['type', 'brand', 'model', 'caliber', 'serial_number', 'registry_system', 'registry_number']),
                    'craf_number' => trim($data->crafNumber),
                    'craf_valid_until' => $data->crafValidUntil,
                    'transit_doc_type' => $data->transitDocType,
                    'transit_doc_number' => trim($data->transitDocNumber),
                    'transit_doc_issuer' => trim($data->transitDocIssuer),
                    'transit_doc_valid_until' => $data->transitDocValidUntil,
                    'transit_doc_archived' => $data->transitDocArchived,
                    'service_requested' => trim($data->serviceRequested),
                    'status' => ServiceOrderStatus::Open,
                    'received_at' => now(),
                    'created_by' => $actor->id,
                ]);

                $movement = $this->applyMovement->handle($firearm, $order, MovementDirection::In, $actor);

                activity()
                    ->causedBy($actor)
                    ->performedOn($order)
                    ->event('custody.entry')
                    ->withProperties(['service_order_id' => $order->id, 'code' => $order->code, 'movement_id' => $movement->id])
                    ->log('Entrada registrada');

                return $order;
            }, attempts: 3);
        } catch (QueryException $e) {
            // Corrida entre duas entradas (uq_firearms_brand_serial_active ou uq_service_orders_one_open_per_firearm).
            // Capturado fora da transação: no PostgreSQL ela fica abortada depois do erro (F2-006).
            if ($e->getCode() === '23505' && (str_contains($e->getMessage(), 'uq_firearms_brand_serial_active')
                || str_contains($e->getMessage(), 'uq_service_orders_one_open_per_firearm'))) {
                throw new FirearmAlreadyPresentException;
            }

            throw $e;
        }
    }

    /** Validações fora do lock; devolve o dono já conferido. */
    private function validate(RegisterFirearmEntryData $data, string $brand, string $serial): Owner
    {
        $errors = [];

        // Owner::find ignora arquivados (soft delete).
        $owner = Owner::find($data->ownerId);
        if ($owner === null || ! $owner->is_active) {
            $errors['owner_id'] = 'O proprietário precisa estar cadastrado, ativo e não arquivado.';
        }

        if (! Documents::isValidSerial($serial)) {
            $errors['serial_number'] = 'Número de série vazio ou inválido: use letras, números, ponto, barra e hífen, com ao menos uma letra ou número. Arma sem série legível não pode ser cadastrada.';
        }

        $required = [
            'brand' => [$brand, 'Informe a marca.'],
            'model' => [$data->model, 'Informe o modelo.'],
            'caliber' => [$data->caliber, 'Informe o calibre.'],
            'registry_number' => [$data->registryNumber, 'Informe o número do registro SINARM/SIGMA.'],
            'craf_number' => [$data->crafNumber, 'Informe o número do CRAF.'],
            'transit_doc_number' => [$data->transitDocNumber, 'Informe o número da guia ou do porte.'],
            'transit_doc_issuer' => [$data->transitDocIssuer, 'Informe o emissor da guia ou do porte.'],
            'service_requested' => [$data->serviceRequested, 'Informe o serviço solicitado.'],
        ];

        foreach ($required as $field => [$value, $message]) {
            if (trim($value) === '') {
                $errors[$field] = $message;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $owner;
    }
}
