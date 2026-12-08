<?php

namespace App\Training\Domain\Exception;
use Exception;

/**
 * El ejercicio no existe, no es de quien lo pide o su id está mal formado. Las tres salen igual (404): decir
 * "existe, pero no es tuyo" confirmaría a cualquiera que ese id es válido.
 */
final class ExerciseNotFoundException extends Exception {
    public function __construct(
        string $message = "El ejercicio no existe o no es del usuario"
    ){
        parent::__construct($message);
    }
}
