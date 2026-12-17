<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\ValueObject\UserTimeZone;
use DateTimeImmutable;
use DateTimeZone;

/**
 * La semana en que cuenta una sesión: de lunes a domingo, en la zona horaria de la persona. Una sesión del domingo a
 * las 23:30 en Ciudad de México ya es lunes en UTC, y cuenta en la semana de ese domingo.
 */
final class TrainingWeek {
    private const SECONDS_PER_DAY = 86400;

    private function __construct(
        private readonly int $number,
    ){}

    public static function of(DateTimeImmutable $instant, UserTimeZone $zone) : self {
        // El día del calendario en esa zona, contado desde el 1 de enero de 1970 (que fue jueves). La fecha ya es la
        // local, así que se cuenta en UTC, donde todos los días duran lo mismo (sin horario de verano).
        $midnight = new DateTimeImmutable($zone->dateOf($instant), new DateTimeZone('UTC'));
        $day = intdiv($midnight->getTimestamp(), self::SECONDS_PER_DAY);
        // +3 para que el corte caiga en lunes: el día 4 (lunes 5 de enero de 1970) empieza la semana 1.
        return new self(intdiv($day + 3, 7));
    }

    /**
     * Dos instantes de la misma semana dan el mismo número, y semanas seguidas dan números seguidos (también al cambiar
     * de año). El número solo sirve para comparar.
     */
    public function number() : int {
        return $this->number;
    }
}
