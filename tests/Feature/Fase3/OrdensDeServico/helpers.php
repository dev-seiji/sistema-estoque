<?php

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\Actions\Custody\RegisterFirearmExitAction;
use App\DTOs\RegisterFirearmEntryData;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;

function osUsuario(string $papel): User
{
    return User::factory()->create()->assignRole($papel);
}

/** Entrada direto pela Action, para montar o estado das telas. */
function osEntrada(Owner $dono, User $ator, array $campos = []): ServiceOrder
{
    return app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(...$campos + [
        'ownerId' => $dono->id, 'type' => FirearmType::Pistola, 'brand' => 'TAURUS', 'model' => 'G2C',
        'caliber' => '9MM', 'serialNumber' => 'ABC12345', 'registrySystem' => RegistrySystem::Sinarm,
        'registryNumber' => 'REG55667788', 'crafNumber' => 'CRAF778899', 'crafValidUntil' => CarbonImmutable::parse('2030-01-01'),
        'transitDocType' => TransitDocType::GuiaPf, 'transitDocNumber' => 'GUIA44332211', 'transitDocIssuer' => 'PF',
        'transitDocValidUntil' => CarbonImmutable::parse('2027-01-01'), 'transitDocArchived' => true,
        'serviceRequested' => 'Limpeza geral',
    ]), $ator);
}

function osSaida(ServiceOrder $os, User $ator): ServiceOrder
{
    return app(RegisterFirearmExitAction::class)->execute($os, new RegisterFirearmExitData(
        servicePerformed: 'Troca de mola', deliveredToName: 'Quem Retira',
        deliveredToDocument: $os->owner_snapshot['responsible_cpf'] ?? $os->owner_snapshot['document'],
        deliveredToIdDoc: 'RG 99.888.777-6', returnTransitDocNumber: 'RET66554433',
        returnTransitDocValidUntil: CarbonImmutable::parse('2027-02-01'),
    ), $ator)->fresh();
}

/** Dados do formulário de entrada. */
function osFormEntrada(Owner $dono, array $campos = []): array
{
    return $campos + [
        'owner_id' => $dono->id, 'type' => 'pistola', 'brand' => 'glock', 'model' => 'G17', 'caliber' => '9MM',
        'serial_number' => 'xyz 987', 'registry_system' => 'sinarm', 'registry_number' => 'REG1',
        'craf_number' => 'CRAF1', 'craf_valid_until' => '2030-01-01', 'transit_doc_type' => 'guia_pf',
        'transit_doc_number' => 'GUIA1', 'transit_doc_issuer' => 'PF', 'transit_doc_valid_until' => null,
        'transit_doc_archived' => true, 'service_requested' => 'Revisão',
    ];
}
