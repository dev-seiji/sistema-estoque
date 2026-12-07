<?php

namespace App\Exceptions\Domain;

final class FirearmNotPresentException extends DomainException
{
    public function __construct(string $message = 'A arma não está na oficina: não há OS aberta para ela.')
    {
        parent::__construct($message);
    }
}
