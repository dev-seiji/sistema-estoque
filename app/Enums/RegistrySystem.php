<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RegistrySystem: string implements HasLabel
{
    case Sinarm = 'sinarm';
    case Sigma = 'sigma';

    public function label(): string
    {
        return match ($this) {
            self::Sinarm => 'SINARM',
            self::Sigma => 'SIGMA',
        };
    }

    public function getLabel(): ?string
    {
        return $this->label();
    }
}
