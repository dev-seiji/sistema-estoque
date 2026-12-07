<?php

namespace App\Exceptions;

final class ArchiveNotAllowedException extends DomainException
{
    public function __construct(string $message = 'Este cadastro não pode ser arquivado agora.')
    {
        parent::__construct($message);
    }
}
