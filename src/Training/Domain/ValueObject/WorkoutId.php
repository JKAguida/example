<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;

/**
 * El id de una sesión de entrenamiento. Lo genera el navegador al pulsar "Iniciar rutina" (puede no haber red), y es el
 * mismo mientras la sesión está en curso y cuando se termina: así otro dispositivo sabe que ya se terminó, y terminar
 * dos veces no la duplica.
 */
final class WorkoutId {
    private function __construct(private readonly UUIDv7 $uuidv7) {}

    public static function generate() : self {
        return new self(UUIDv7::generate());
    }

    /** Para lo guardado: un valor que no es un UUIDv7 es CorruptedPersistedDataException (500). */
    public static function fromString(string $value) : self {
        return new self(UUIDv7::fromString($value));
    }

    /**
     * Para lo que manda el cliente: un id mal formado es un error suyo (400). Misma regla que UUIDv7, sin copiarla
     * (como RoutineId::isWellFormed()).
     */
    public static function isWellFormed(string $value) : bool {
        try {
            UUIDv7::fromString($value);
            return true;
        } catch (CorruptedPersistedDataException) {
            return false;
        }
    }

    public function equals(WorkoutId $other) : bool {
        return $this->value() === $other->value();
    }

    public function value() : string {
        return $this->uuidv7->value();
    }
}
