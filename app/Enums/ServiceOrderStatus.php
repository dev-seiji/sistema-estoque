<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceOrderStatus: string implements HasLabel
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
}
