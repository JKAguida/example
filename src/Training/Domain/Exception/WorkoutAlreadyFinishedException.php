<?php

namespace App\Training\Domain\Exception;
use Exception;

/**
 * La sesión en curso que manda un dispositivo ya se terminó (409 WORKOUT_FINISHED): su id es el de una sesión
 * guardada del usuario, seguramente terminada en otro dispositivo. Ya no se puede continuar; el dispositivo borra su
 * copia.
 */
final class WorkoutAlreadyFinishedException extends Exception {
    public function __construct(string $message = "La sesión ya se terminó y no se puede continuar"){
        parent::__construct($message);
    }
}
