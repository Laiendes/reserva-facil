<?php

namespace App\Exceptions\Domain;

/** The new opening hours would leave a confirmed future or ongoing reservation outside them (CA-03.6). */
class SpaceHoursConflictException extends DomainException
{
    public function __construct()
    {
        parent::__construct('O novo horário conflita com reservas existentes.', 409, 'space_hours_conflict');
    }
}
