<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

final class ExerciseName {
    public const MAX_LENGTH = 60;

    private function __construct(private readonly string $value) {}

    /**
     * Lo que escribe el cliente. Cualquier letra, número o signo ("Press 45°", "Curl (EZ)"), pero en una sola
     * línea: ningún carácter de control (\p{Cc}: saltos, tabuladores, nulos, escapes de terminal) ni los
     * separadores de línea y párrafo de Unicode (U+2028, U+2029).
     */
    public static function create(string $txt) : self {
        // Los espacios de los extremos no cuentan ni se guardan: así un nombre de solo espacios queda vacío.
        $name = trim($txt);
        if ($name === '') throw new InvalidInputException("El nombre del ejercicio no puede estar vacío");
        // "u": la expresión lee UTF-8; con un texto que no es UTF-8 válido preg_match devuelve false.
        if (preg_match('/[\p{Cc}\x{2028}\x{2029}]/u', $name) !== 0) {
            throw new InvalidInputException("El nombre del ejercicio no admite saltos de línea ni caracteres de control");
        }
        // mb_strlen cuenta caracteres: "á" ocupa 2 bytes, y strlen la contaría dos veces.
        if (mb_strlen($name, 'UTF-8') > self::MAX_LENGTH) {
            throw new InvalidInputException("El nombre del ejercicio admite como máximo " . self::MAX_LENGTH . " caracteres");
        }
        return new self($name);
    }

    /**
     * Para el valor guardado en la base: misma regla, pero si no la cumple el problema es del servidor.
     * El mensaje no copia el nombre, que lo escribió el usuario; la regla que falló va en la previa.
     */
    public static function fromString(string $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(
                message:"Un nombre de ejercicio guardado en la base no cumple la regla de ExerciseName. Motivo: ",
                previous:$e
            );
        }
    }

    public function value() : string {
        return $this->value;
    }
}
