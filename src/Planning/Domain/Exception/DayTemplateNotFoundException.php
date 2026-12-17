<?php

namespace App\Planning\Domain\Exception;
use Exception;

/** La plantilla no existe, no es de quien la pide o su id está mal formado: las tres salen igual (404). */
final class DayTemplateNotFoundException extends Exception {
    public function __construct(
        string $message = "La plantilla no existe o no es del usuario"
    ){
        parent::__construct($message);
    }
}
