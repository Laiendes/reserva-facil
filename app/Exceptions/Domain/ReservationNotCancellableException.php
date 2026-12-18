<?php

namespace App\Exceptions\Domain;

class ReservationNotCancellableException extends DomainException
{
    public function __construct()
    {
        parent::__construct('A reserva não pode ser cancelada.', 409, 'reservation_not_cancellable');
    }
}
