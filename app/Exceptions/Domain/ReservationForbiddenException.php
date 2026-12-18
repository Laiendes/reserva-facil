<?php

namespace App\Exceptions\Domain;

class ReservationForbiddenException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Acesso não permitido.', 403, 'forbidden');
    }
}
