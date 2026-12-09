<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\DTOs\RegisterFirearmEntryData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;

/** Entrada pela Action real: deixa uma OS aberta e a arma presente na oficina. */
function cadastrosAbrirOs(Owner $owner, User $actor, string $serial, string $brand = 'TAURUS'): ServiceOrder
{
    return app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
        ownerId: $owner->id, type: FirearmType::Pistola, brand: $brand, model: 'G2C', caliber: '9MM',
        serialNumber: $serial, registrySystem: RegistrySystem::Sinarm, registryNumber: 'REG'.$serial,
        crafNumber: 'CRAF1', crafValidUntil: null, transitDocType: TransitDocType::Porte,
        transitDocNumber: 'GUIA1', transitDocIssuer: 'PF', transitDocValidUntil: null,
        transitDocArchived: true, serviceRequested: 'limpeza',
    ), $actor);
}
