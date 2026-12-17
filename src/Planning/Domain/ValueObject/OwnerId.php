<?php

namespace App\Planning\Domain\ValueObject;
use App\Shared\Domain\ValueObject\UUIDv7;

/**
 * El dueño de una plantilla o de un día planificado: el usuario que tiene la sesión. Es el mismo id que el de Auth,
 * pero Planning no importa nada de Auth ni de Training; cada bounded context habla su propio lenguaje.
 * No tiene generate(): Planning nunca crea dueños, solo los recibe (del access token o de la base).
 */
final class OwnerId {
    private function __construct(private readonly UUIDv7 $uuidv7) {}

    public static function fromString(string $value) : self {
        return new self(UUIDv7::fromString($value));
    }

    public function equals(OwnerId $other) : bool {
        return $this->value() === $other->value();
    }

    public function value() : string {
        return $this->uuidv7->value();
    }
}
