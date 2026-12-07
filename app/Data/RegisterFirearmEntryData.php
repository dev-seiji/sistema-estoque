<?php

namespace App\Data;

use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use Carbon\CarbonImmutable;

final readonly class RegisterFirearmEntryData
{
    public function __construct(
        public int $ownerId,
        public FirearmType $type,
        public string $brand,
        public string $model,
        public string $caliber,
        public string $serialNumber,
        public RegistrySystem $registrySystem,
        public string $registryNumber,
        public string $crafNumber,
        public ?CarbonImmutable $crafValidUntil,
        public TransitDocType $transitDocType,
        public string $transitDocNumber,
        public string $transitDocIssuer,
        public ?CarbonImmutable $transitDocValidUntil,
        public bool $transitDocArchived,
        public string $serviceRequested,
    ) {}
}
