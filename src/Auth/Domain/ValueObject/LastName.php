<?php

namespace App\Auth\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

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

    /** Para el valor guardado en la base: ver UserName::fromString(). */
    public static function fromString(string $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(
                message:"Unos apellidos guardados en la base no cumplen la regla de LastName. Motivo: ",
                previous:$e
            );
        }
    }

    public function value() : string{
        return $this->value;
    }
}