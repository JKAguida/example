<?php

namespace App\Auth\Domain\Exception;
use Exception;
use Throwable;

final class InvalidTokenException extends Exception {
    public function __construct(string $msg="El token no es válido", ?Throwable $previous = null){
        parent::__construct($msg, 0, $previous);
    }
}