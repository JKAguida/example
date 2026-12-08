<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/** Series de una entrada de rutina: de 1 a 20. */
final class Sets {
    public const MIN = 1;
    public const MAX = 20;

    private function __construct(private readonly int $value) {}

    public static function create(int $value) : self {
        if ($value < self::MIN || $value > self::MAX) {
            throw new InvalidInputException("Las series van de " . self::MIN . " a " . self::MAX);
        }
        return new self($value);
    }

    public static function fromStored(int $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Unas series guardadas no cumplen la regla de Sets. Motivo: ", previous:$e);
        }
    }

    public function value() : int {
        return $this->value;
    }
}
