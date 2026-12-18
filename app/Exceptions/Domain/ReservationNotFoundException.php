<?php

namespace App\Exceptions\Domain;

class ReservationNotFoundException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Recurso não encontrado.', 404, 'not_found');
    }
}
