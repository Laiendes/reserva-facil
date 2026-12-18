<?php

namespace App\Exceptions\Domain;

class SpaceInactiveException extends DomainException
{
    public function __construct()
    {
        parent::__construct('O espaço está inativo.', 409, 'space_inactive');
    }
}
