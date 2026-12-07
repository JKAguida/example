<?php

namespace App\Auth\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

final class Email {
    private readonly string $value;

    private function __construct(string $value) {
        $this->value = $value;
    }

    public static function create(string $value) : self {
        $valueLowercase = mb_strtolower($value,'UTF-8');
        return filter_var($valueLowercase,FILTER_VALIDATE_EMAIL) === false ? throw new InvalidInputException("El formato de email no es válido") : new self($valueLowercase);   
    }

    /**
     * Para el valor guardado en la base. Misma regla que create(), pero si no la cumple el problema es
     * del servidor y no del cliente: CorruptedPersistedDataException (500 + log), no InvalidInputException.
     * El mensaje no copia el email, que es un dato personal; la regla que falló va en la excepción previa.
     */
    public static function fromString(string $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(
                message:"Un email guardado en la base no cumple la regla de Email. Motivo: ",
                previous:$e
            );
        }
    }

    public function value() : string {
        return $this->value;
    }

    public function equals(Email $other): bool {
        return $this->value() === $other->value();
    }
}