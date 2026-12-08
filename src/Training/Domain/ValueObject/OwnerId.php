<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\ValueObject\UUIDv7;

/**
 * El dueño de un ejercicio o una rutina: el usuario que tiene la sesión. Es el mismo id que el de Auth, pero
 * Training no importa nada de Auth; cada bounded context habla su propio lenguaje.
 * No tiene generate(): Training nunca crea dueños, solo los recibe (del access token o de la base).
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
