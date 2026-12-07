<?php
namespace App\Shared\Domain\ValueObject;

use Ramsey\Uuid\Uuid;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

final class UUIDv7 {
    /** El formato exacto que produce generate(): versión 7, variante RFC (8, 9, a o b), minúsculas y con guiones. */
    private const CANONICAL_V7 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private readonly string $value;

    private function __construct(string $value){
        $this->value = $value;
    }

    public static function generate() : self {
        $uuid = Uuid::uuid7();
        return new self($uuid->toString());
    }

    /**
     * Uuid::isValid() aceptaba cualquier versión, el UUID nulo, mayúsculas, llaves y el prefijo "urn:uuid:".
     * La expresión termina en \z y no en $, porque $ deja pasar un salto de línea al final.
     */
    public static function fromString(string $value) : self  {
        return preg_match(self::CANONICAL_V7, $value) === 1 ? new self($value) : throw new CorruptedPersistedDataException("El valor no es un UUID v7 con el formato que genera la app");
    }

    public function value(): string {
        return $this->value;
    }

    public function equals(UUIDv7 $uuid): bool {
        return $this->value === $uuid->value;
    }
}
