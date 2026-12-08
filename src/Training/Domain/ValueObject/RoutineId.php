<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;

final class RoutineId {
    private function __construct(private readonly UUIDv7 $uuidv7) {}

    public static function generate() : self {
        return new self(UUIDv7::generate());
    }

    /** Para lo guardado: un valor que no es un UUIDv7 es CorruptedPersistedDataException (500). */
    public static function fromString(string $value) : self {
        return new self(UUIDv7::fromString($value));
    }

    /**
     * Para lo que manda el cliente: un id mal formado es una rutina que no existe (404), no un dato corrupto.
     * Misma regla que UUIDv7, sin copiarla (como ExerciseId::isWellFormed()).
     */
    public static function isWellFormed(string $value) : bool {
        try {
            UUIDv7::fromString($value);
            return true;
        } catch (CorruptedPersistedDataException) {
            return false;
        }
    }

    public function equals(RoutineId $other) : bool {
        return $this->value() === $other->value();
    }

    public function value() : string {
        return $this->uuidv7->value();
    }
}
