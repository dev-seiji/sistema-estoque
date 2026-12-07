<?php

namespace App\Exceptions;

final class FirearmAlreadyPresentException extends DomainException
{
    public function __construct(string $message = 'A arma já está na oficina com uma OS aberta.')
    {
        parent::__construct($message);
    }
}
