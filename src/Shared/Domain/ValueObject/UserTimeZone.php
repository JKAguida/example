<?php

namespace App\Shared\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * La zona horaria de quien hace la petición, tal como la da el navegador (Intl): un nombre de la base de datos de zonas
 * (IANA) que PHP conozca, escrito exactamente así ("America/Mexico_City"). No se guarda: llega en cada petición, así
 * que si la persona viaja, los días se cuentan donde esté.
 *
 * Sirve para saber en qué día del calendario cae un instante: las fechas se guardan en UTC, y las 23:30 de un domingo
 * en Ciudad de México ya son lunes en UTC. Cómo se agrupan esos días en semanas lo decide cada contexto.
 */
final class UserTimeZone {
    private const UNKNOWN_ZONE = "La zona horaria no es una de las que conoce el servidor";

    private function __construct(
        private readonly string $value,
        private readonly DateTimeZone $zone,
    ){}

    /**
     * Solo nombres de la lista de PHP, comparados tal cual. DateTimeZone acepta más cosas (desfases como "+05:00",
     * abreviaturas, el nombre en minúsculas o con espacios), pero el navegador nunca las manda.
     *
     * @throws InvalidInputException
     */
    public static function create(string $value) : self {
        if (!in_array($value, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new InvalidInputException(self::UNKNOWN_ZONE);
        }
        try {
            return new self($value, new DateTimeZone($value));
        } catch (Exception $e) {
            // Con la base de zonas del sistema, la lista de PHP puede traer archivos que no son zonas ("leapseconds").
            throw new InvalidInputException(self::UNKNOWN_ZONE, previous: $e);
        }
    }

    public function value() : string {
        return $this->value;
    }

    /** La fecha del calendario (YYYY-MM-DD) que es en esta zona en ese instante, venga en la zona que venga. */
    public function dateOf(DateTimeImmutable $instant) : string {
        return $instant->setTimezone($this->zone)->format('Y-m-d');
    }
}
