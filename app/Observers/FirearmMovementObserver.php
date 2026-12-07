<?php

namespace App\Observers;

use App\Exceptions\Domain\ImmutableRecordException;
use App\Models\FirearmMovement;

class FirearmMovementObserver
{
    public function updating(FirearmMovement $movement): never
    {
        throw new ImmutableRecordException('firearm_movements');
    }

    public function deleting(FirearmMovement $movement): never
    {
        throw new ImmutableRecordException('firearm_movements');
    }
}
