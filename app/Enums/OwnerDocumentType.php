<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum OwnerDocumentType: string implements HasLabel
{
    case Cpf = 'cpf';
    case Cnpj = 'cnpj';

    public function label(): string
    {
        return match ($this) {
            self::Cpf => 'CPF',
            self::Cnpj => 'CNPJ',
        };
    }

    public function getLabel(): ?string
    {
        return $this->label();
    }
}
