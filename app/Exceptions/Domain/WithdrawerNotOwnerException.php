<?php

namespace App\Exceptions\Domain;

final class WithdrawerNotOwnerException extends DomainException
{
    public function __construct(string $message = 'Quem está retirando não é o proprietário da arma.')
    {
        parent::__construct($message);
    }
}
