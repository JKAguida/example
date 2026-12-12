<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * La zona horaria de quien pide sus estadísticas, tal como la da el navegador (Intl): un nombre de la base de datos de
 * zonas (IANA) que PHP conozca, escrito exactamente así ("America/Mexico_City"). No se guarda: llega en cada petición,
 * así que si la persona viaja, las semanas se cuentan donde esté.
 *
 * Sirve para contar semanas de lunes a domingo en su hora: las fechas se guardan en UTC, y una sesión del domingo a las
 * 23:30 en Ciudad de México ya es lunes en UTC.
 */
final class UserTimeZone {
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
            throw new InvalidInputException("La zona horaria no es una de las que conoce el servidor");
        }
        return new self($value, new DateTimeZone($value));
    }

    public function value() : string {
        return $this->value;
    }

    /**
     * Un número por semana de lunes a domingo, en esta zona: dos instantes de la misma semana dan el mismo número, y
     * semanas seguidas dan números seguidos (también al cambiar de año). El número solo sirve para comparar.
     */
    public function weekOf(DateTimeImmutable $instant) : int {
        // El día del calendario en esta zona, contado desde el 1 de enero de 1970 (que fue jueves): los segundos en la
        // hora local (el instante más el desfase de ese día, que cambia con el horario de verano), en días enteros.
        $local = $instant->setTimezone($this->zone);
        $day = intdiv($local->getTimestamp() + $local->getOffset(), 86400);
        // +3 para que el corte caiga en lunes: el día 4 (lunes 5 de enero de 1970) empieza la semana 1.
        return intdiv($day + 3, 7);
    }
}
