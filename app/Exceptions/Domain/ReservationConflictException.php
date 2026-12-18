<?php

namespace App\Exceptions\Domain;

class ReservationConflictException extends DomainException
{
    public function __construct()
    {
        parent::__construct('O espaço já está reservado neste período.', 409, 'reservation_conflict');
    }
}
