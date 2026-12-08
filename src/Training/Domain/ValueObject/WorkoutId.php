<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\ValueObject\UUIDv7;

/** El id de una sesión de entrenamiento. El cliente no manda ninguno: no hace falta isWellFormed(). */
final class WorkoutId {
    private function __construct(private readonly UUIDv7 $uuidv7) {}

    public static function generate() : self {
        return new self(UUIDv7::generate());
    }

    /** Para lo guardado: un valor que no es un UUIDv7 es CorruptedPersistedDataException (500). */
    public static function fromString(string $value) : self {
        return new self(UUIDv7::fromString($value));
    }

    public function equals(WorkoutId $other) : bool {
        return $this->value() === $other->value();
    }

    public function value() : string {
        return $this->uuidv7->value();
    }
}
