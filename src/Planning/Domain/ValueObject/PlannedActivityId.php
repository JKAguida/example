<?php

namespace App\Planning\Domain\ValueObject;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;

/** Una actividad de un día planificado. Si vino de una plantilla, su id no es el de la actividad de la plantilla. */
final class PlannedActivityId {
    private function __construct(private readonly UUIDv7 $uuidv7) {}

    public static function generate() : self {
        return new self(UUIDv7::generate());
    }

    /** Para lo guardado: un valor que no es un UUIDv7 es CorruptedPersistedDataException (500). */
    public static function fromString(string $value) : self {
        return new self(UUIDv7::fromString($value));
    }

    /**
     * Para lo que manda el cliente: un id mal formado es una actividad que no está en el día (404), no un dato corrupto.
     * Misma regla que UUIDv7, sin copiarla.
     */
    public static function isWellFormed(string $value) : bool {
        try {
            UUIDv7::fromString($value);
            return true;
        } catch (CorruptedPersistedDataException) {
            return false;
        }
    }

    public function equals(PlannedActivityId $other) : bool {
        return $this->value() === $other->value();
    }

    public function value() : string {
        return $this->uuidv7->value();
    }
}
