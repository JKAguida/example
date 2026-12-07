<?php

namespace App\Auth\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;

final class LastName {
    private readonly string $value;

    private function __construct(string $lastName) {
        $this->value = $lastName;
    }

    public static function create(string $txt) : self {
        // Misma regla que UserName: ver los comentarios allí.
        $lastName = trim($txt);
        if(!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ ]+$/u',$lastName)){
            throw new InvalidInputException("Solo se admiten letras");
        } else {
            $letters = mb_strlen($lastName,'UTF-8');
            return $letters < 3 || $letters > 32 ? throw new InvalidInputException("Se debe tener al menos 3 letras y un máximo de 32") : new self($lastName);
        }
    }

    public function value() : string{
        return $this->value;
    }
}