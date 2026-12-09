<?php

namespace App\Filament\Resources\ServiceOrders\Pages;

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\DTOs\RegisterFirearmEntryData;
use App\Filament\Resources\ServiceOrders\ServiceOrderResource;
use App\Filament\Support\DomainGuard;
use App\Models\ServiceOrder;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Entrada da arma: sempre pela RegisterFirearmEntryAction (arquitetura 3.2). */
class CreateServiceOrder extends CreateRecord
{
    protected static string $resource = ServiceOrderResource::class;

    protected static bool $canCreateAnother = false;

    protected static ?string $title = 'Registrar entrada';

    /** ?dono=ID: "Nova OS para o mesmo dono"; ?duplicar=ID: "Estornar e Duplicar". */
    protected function fillForm(): void
    {
        $data = ['transit_doc_archived' => false, 'owner_id' => request()->integer('dono') ?: null];

        if ($from = ServiceOrder::find(request()->integer('duplicar'))) {
            $data = [
                ...$from->firearm_snapshot,
                ...$from->only(['owner_id', 'craf_number', 'transit_doc_number', 'transit_doc_issuer',
                    'transit_doc_archived', 'service_requested']),
                'transit_doc_type' => $from->transit_doc_type,
                'craf_valid_until' => $from->craf_valid_until?->toDateString(),
                'transit_doc_valid_until' => $from->transit_doc_valid_until?->toDateString(),
            ];
        }

        $this->form->fill($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $date = fn (?string $value) => $value ? CarbonImmutable::parse($value) : null;

        return DomainGuard::run($this->getCreateFormAction(), fn () => app(RegisterFirearmEntryAction::class)->execute(
            new RegisterFirearmEntryData(
                ownerId: (int) $data['owner_id'],
                type: $data['type'],
                brand: $data['brand'],
                model: $data['model'],
                caliber: $data['caliber'],
                serialNumber: $data['serial_number'],
                registrySystem: $data['registry_system'],
                registryNumber: $data['registry_number'],
                crafNumber: $data['craf_number'],
                crafValidUntil: $date($data['craf_valid_until'] ?? null),
                transitDocType: $data['transit_doc_type'],
                transitDocNumber: $data['transit_doc_number'],
                transitDocIssuer: $data['transit_doc_issuer'],
                transitDocValidUntil: $date($data['transit_doc_valid_until'] ?? null),
                transitDocArchived: (bool) ($data['transit_doc_archived'] ?? false),
                serviceRequested: $data['service_requested'],
            ),
            auth()->user(),
        ));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Entrada registrada';
    }
}
