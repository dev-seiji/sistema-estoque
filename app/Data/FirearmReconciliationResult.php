<?php

namespace App\Data;

final readonly class FirearmReconciliationResult
{
    /**
     * @param  list<array{kind: string, firearm_id: ?int, service_order_id: ?int, expected_open_service_order_id: ?int, actual_open_service_order_id: ?int}>  $discrepancies
     */
    public function __construct(
        public int $firearmsChecked,
        public array $discrepancies,
    ) {}

    public function hasDiscrepancies(): bool
    {
        return $this->discrepancies !== [];
    }

    public function status(): string
    {
        return $this->hasDiscrepancies() ? 'mismatch_detected' : 'ok';
    }
}
