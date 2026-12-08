<?php

namespace App\Training\Domain\Exception;
use Exception;

/** El dueño ya tiene otra rutina con ese nombre, sin distinguir mayúsculas. */
final class RoutineNameAlreadyExistsException extends Exception {
    public function __construct(string $message){
        parent::__construct($message);
    }
}
