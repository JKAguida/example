<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/** Rango de repeticiones de una entrada: de 1 a 100, con mínimo ≤ máximo. Un número fijo es 10-10. */
final class RepRange {
    public const MIN = 1;
    public const MAX = 100;

    private function __construct(private readonly int $min, private readonly int $max) {}

    public static function create(int $min, int $max) : self {
        if ($min < self::MIN || $max > self::MAX) {
            throw new InvalidInputException("Las repeticiones van de " . self::MIN . " a " . self::MAX);
        }
        if ($min > $max) {
            throw new InvalidInputException("El mínimo de repeticiones no puede ser mayor que el máximo");
        }
        return new self($min, $max);
    }

    public static function fromStored(int $min, int $max) : self {
        try {
            return self::create($min, $max);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Un rango de repeticiones guardado no cumple la regla de RepRange. Motivo: ", previous:$e);
        }
    }

    public function min() : int {
        return $this->min;
    }

    public function max() : int {
        return $this->max;
    }
}
