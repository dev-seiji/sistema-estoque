<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TransitDocType: string implements HasLabel
{
    case GuiaPf = 'guia_pf';
    case GuiaEb = 'guia_eb';
    case Porte = 'porte';

    public function label(): string
    {
        return match ($this) {
            self::GuiaPf => 'Guia de tráfego (PF)',
            self::GuiaEb => 'Guia de tráfego (Exército)',
            self::Porte => 'Porte de arma',
        };
    }

    public function getLabel(): ?string
    {
        return $this->label();
    }
}
