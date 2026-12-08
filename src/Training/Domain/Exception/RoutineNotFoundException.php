<?php

namespace App\Training\Domain\Exception;
use Exception;

/** La rutina no existe, no es de quien la pide o su id está mal formado: las tres salen igual (404). */
final class RoutineNotFoundException extends Exception {
    public function __construct(
        string $message = "La rutina no existe o no es del usuario"
    ){
        parent::__construct($message);
    }
}
