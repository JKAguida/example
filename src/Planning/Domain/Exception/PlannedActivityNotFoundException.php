<?php

namespace App\Planning\Domain\Exception;
use Exception;

/** La actividad no está en ese día del usuario o su id está mal formado: salen igual (404). */
final class PlannedActivityNotFoundException extends Exception {
    public function __construct(
        string $message = "La actividad no está en ese día del usuario"
    ){
        parent::__construct($message);
    }
}
