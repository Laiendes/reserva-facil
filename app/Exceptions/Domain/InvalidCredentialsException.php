<?php

namespace App\Exceptions\Domain;

/** Generic on purpose: it never reveals whether the e-mail belongs to an account. */
class InvalidCredentialsException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Credenciais inválidas.', 401, 'invalid_credentials');
    }
}
