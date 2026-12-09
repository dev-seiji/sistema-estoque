<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MovementDirection: string implements HasLabel
{
    case In = 'in';
    case Out = 'out';

    public function label(): string
    {
        return match ($this) {
            self::In => 'Entrada',
            self::Out => 'Saída',
        };
    }

    public function getLabel(): ?string
    {
        return $this->label();
    }
}
