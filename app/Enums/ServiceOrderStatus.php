<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ServiceOrderStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Delivered = 'delivered';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberta',
            self::Delivered => 'Entregue',
            self::Reversed => 'Estornada',
        };
    }

    public function getLabel(): ?string
    {
        return $this->label();
    }

    /** Cor da bolinha na etiqueta (D24): primary é neutro/branco no tema escuro. */
    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'primary',
            self::Delivered => 'gray',
            self::Reversed => 'danger',
        };
    }
}
