<?php

namespace App\Exceptions\Domain;

final class ImmutableRecordException extends DomainException
{
    public function __construct(?string $table = null)
    {
        parent::__construct($table === null
            ? 'Este registro é imutável e não pode ser alterado nem apagado.'
            : "Registros da tabela {$table} são imutáveis e não podem ser alterados nem apagados.");
    }
}
