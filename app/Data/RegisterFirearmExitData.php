<?php

namespace App\Data;

use Carbon\CarbonImmutable;

final readonly class RegisterFirearmExitData
{
    public function __construct(
        public int $serviceOrderId,
        public string $servicePerformed,
        public string $deliveredToName,
        public string $deliveredToDocument, // CPF
        public string $deliveredToIdDoc,
        public ?string $returnTransitDocNumber,
        public ?CarbonImmutable $returnTransitDocValidUntil,
    ) {}
}
