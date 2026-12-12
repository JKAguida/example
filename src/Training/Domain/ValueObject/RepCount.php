<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * Las repeticiones que se hicieron en una serie: de 1 a 100, el mismo rango que las planeadas (RepRange). Son
 * opcionales: una serie marcada sin repeticiones no lleva RepCount, sino null.
 */
final class RepCount {
    public const MIN = RepRange::MIN;
    public const MAX = RepRange::MAX;

    private function __construct(private readonly int $value) {}

    public static function create(int $value) : self {
        if ($value < self::MIN || $value > self::MAX) {
            throw new InvalidInputException("Las repeticiones de una serie van de " . self::MIN . " a " . self::MAX);
        }
        return new self($value);
    }

    public static function fromStored(int $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Unas repeticiones guardadas no cumplen la regla de RepCount. Motivo: ", previous:$e);
        }
    }

    public function value() : int {
        return $this->value;
    }
}
