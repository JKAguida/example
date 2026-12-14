<?php

namespace App\Training\Domain\Exception;
use Exception;

/**
 * Lo que manda un dispositivo no parte de la sesión en curso que hay guardada (409 WORKOUT_CONFLICT): otro
 * dispositivo la cambió (versión vieja), se descartó, o el usuario ya tiene otra sesión en curso. El dispositivo pide
 * otra vez la sesión en curso y sigue desde ahí. El mensaje es para el log: dice cuál de los casos fue.
 */
final class WorkoutInProgressConflictException extends Exception {
    public function __construct(string $message = "La sesión en curso guardada no es la de la que parte el dispositivo"){
        parent::__construct($message);
    }
}
