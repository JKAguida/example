<?php

namespace App\Auth\Application\Security;

interface TokenValidatorInterface {
    /** @return array{sub:string} el usuario del token */
    public function verify(string $jwt):array;
}