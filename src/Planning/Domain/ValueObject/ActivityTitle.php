<?php

namespace App\Planning\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/** Qué se va a hacer: "Dormir", "Comprar pan". Puede repetirse en el mismo día. */
final class ActivityTitle {
    public const MAX_LENGTH = 100;

    private function __construct(private readonly string $value) {}

    /**
     * Lo que escribe el cliente: cualquier letra, número o signo, en una sola línea. Los espacios de los extremos no
     * cuentan ni se guardan.
     */
    public static function create(string $txt) : self {
        $title = trim($txt);
        if ($title === '') throw new InvalidInputException("El título de la actividad no puede estar vacío");
        // "u": la expresión lee UTF-8; con un texto que no es UTF-8 válido preg_match devuelve false.
        if (preg_match('/[\p{Cc}\x{2028}\x{2029}]/u', $title) !== 0) {
            throw new InvalidInputException("El título de la actividad no admite saltos de línea ni caracteres de control");
        }
        if (mb_strlen($title, 'UTF-8') > self::MAX_LENGTH) {
            throw new InvalidInputException("El título de la actividad admite como máximo " . self::MAX_LENGTH . " caracteres");
        }
        return new self($title);
    }

    /** Para el valor guardado: misma regla, pero si no la cumple es un dato corrupto. El mensaje no copia el texto. */
    public static function fromString(string $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(
                message:"Un título de la actividad guardado en la base no cumple la regla de ActivityTitle. Motivo: ",
                previous:$e
            );
        }
    }

    public function value() : string {
        return $this->value;
    }
}
