<?php

namespace App\Planning\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

final class ActivityNotes {
    public const MAX_LENGTH = 500;

    private function __construct(private readonly string $value) {}

    /**
     * Las notas de una actividad: varias líneas, hasta 500 caracteres. Los finales de línea
     * de Windows o de Mac antiguos ("\r\n", "\r") se guardan como "\n"; ningún otro carácter de control.
     */
    public static function create(string $txt) : self {
        $notes = trim(str_replace(["\r\n", "\r"], "\n", $txt));
        if ($notes === '') throw new InvalidInputException("Las notas no pueden estar vacías");
        // Todo carácter de control salvo el salto de línea, y los separadores de Unicode. Con un texto que no
        // es UTF-8 válido preg_match devuelve false, que tampoco es 0.
        if (preg_match('/[^\P{Cc}\n]|[\x{2028}\x{2029}]/u', $notes) !== 0) {
            throw new InvalidInputException("Las notas no admiten caracteres de control");
        }
        if (mb_strlen($notes, 'UTF-8') > self::MAX_LENGTH) {
            throw new InvalidInputException("Las notas admiten como máximo " . self::MAX_LENGTH . " caracteres");
        }
        return new self($notes);
    }

    /** Lo que manda el cliente en un campo opcional: ausente o en blanco es "sin notas". */
    public static function fromOptional(?string $txt) : ?self {
        if ($txt === null || trim($txt) === '') return null;
        return self::create($txt);
    }

    /** Para el valor guardado en la base. El mensaje no copia las notas. */
    public static function fromString(string $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(
                message:"Unas notas de actividad guardadas en la base no cumplen la regla de ActivityNotes. Motivo: ",
                previous:$e
            );
        }
    }

    public function value() : string {
        return $this->value;
    }
}
