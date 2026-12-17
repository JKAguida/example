<?php

namespace App\Planning\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UserTimeZone;
use DateTimeImmutable;

/**
 * Un día del calendario que se puede planificar (YYYY-MM-DD). Es una fecha de reloj de pared, sin hora ni zona: el plan
 * del martes es el del martes aunque viajes. Por eso se guarda como texto y no como un instante.
 *
 * Los límites caen en domingo y sábado para que toda semana, de domingo a sábado, esté entera dentro o fuera.
 */
final class PlanDate {
    /** Domingo */
    public const MIN = '2000-01-02';
    /** Sábado */
    public const MAX = '2099-12-26';

    private function __construct(private readonly string $value) {}

    /**
     * Lo que manda el cliente. Un día que no existe (2026-02-30) se rechaza: DateTimeImmutable lo pasaría al siguiente.
     *
     * @throws InvalidInputException
     */
    public static function create(string $value) : self {
        // \z y no $, que deja pasar un salto de línea al final.
        if (preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidInputException("La fecha no es un día que exista, escrito como AAAA-MM-DD");
        }
        // Con este formato, el orden alfabético es el del calendario.
        if ($value < self::MIN || $value > self::MAX) {
            throw new InvalidInputException("Se puede planificar del " . self::MIN . " al " . self::MAX);
        }
        return new self($value);
    }

    /**
     * Para lo guardado (una columna DATE, que MySQL da con el mismo formato).
     *
     * @throws CorruptedPersistedDataException
     */
    public static function fromString(string $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Una fecha planificada guardada no cumple la regla de PlanDate. Motivo: ", previous:$e);
        }
    }

    /** Qué día es para la persona en ese instante. Con el "ahora" del servidor, su "hoy". */
    public static function at(DateTimeImmutable $instant, UserTimeZone $zone) : self {
        return self::create($zone->dateOf($instant));
    }

    public function value() : string {
        return $this->value;
    }
}
