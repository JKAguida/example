<?php

namespace App\Training\Domain\Exception;
use Exception;

/** El dueño ya tiene otro ejercicio con ese nombre. El mensaje no copia el nombre (va al log). */
final class ExerciseNameAlreadyExistsException extends Exception {
    public function __construct(
        string $message = "Ya hay un ejercicio del usuario con ese nombre"
    ){
        parent::__construct($message);
    }
}
