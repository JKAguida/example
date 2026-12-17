<?php

namespace App\Planning\Domain\Exception;
use Exception;

/** El dueño ya tiene otra plantilla con ese nombre, sin distinguir mayúsculas. */
final class DayTemplateNameAlreadyExistsException extends Exception {
    public function __construct(string $message){
        parent::__construct($message);
    }
}
