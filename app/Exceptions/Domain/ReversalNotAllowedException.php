<?php

namespace App\Exceptions\Domain;

final class ReversalNotAllowedException extends DomainException
{
    public function __construct(string $message = 'Este estorno não é permitido.')
    {
        parent::__construct($message);
    }
}
