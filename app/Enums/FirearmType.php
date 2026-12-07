<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum FirearmType: string implements HasLabel
{
    case Pistola = 'pistola';
    case Revolver = 'revolver';
    case Espingarda = 'espingarda';
    case Carabina = 'carabina';
    case Fuzil = 'fuzil';
    case Outra = 'outra';

    public function label(): string
    {
        return match ($this) {
            self::Pistola => 'Pistola',
            self::Revolver => 'Revólver',
            self::Espingarda => 'Espingarda',
            self::Carabina => 'Carabina',
            self::Fuzil => 'Fuzil',
            self::Outra => 'Outra',
        };
    }

    public function getLabel(): ?string
    {
        return $this->label();
    }
}
