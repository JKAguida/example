<?php

namespace App\Planning\Domain\ValueObject;
use DateTimeImmutable;
use DateTimeZone;

/**
 * La semana de un plan, de domingo a sábado. Los límites de PlanDate caen en domingo y en sábado, así que sus siete días
 * siempre se pueden planificar. Las estadísticas de Training cuentan de lunes a domingo, con su propia semana.
 */
final class PlanWeek {
    private function __construct(private readonly DateTimeImmutable $sunday) {}

    public static function containing(PlanDate $date) : self {
        // En UTC, que no cambia de hora: sumar días a una fecha sin hora da siempre el día que toca.
        $day = new DateTimeImmutable($date->value(), new DateTimeZone('UTC'));
        // "w" es el día de la semana, con el domingo en 0: cuántos días hay que volver atrás.
        return new self($day->modify('-' . $day->format('w') . ' days'));
    }

    /** El domingo */
    public function start() : PlanDate {
        return $this->day(0);
    }

    /** El sábado */
    public function end() : PlanDate {
        return $this->day(6);
    }

    /** @return list<PlanDate> los siete, de domingo a sábado */
    public function dates() : array {
        return array_map($this->day(...), range(0, 6));
    }

    /** El sábado anterior, cuyas actividades pueden seguir el domingo. null en la primera semana que se puede planificar. */
    public function saturdayBefore() : ?PlanDate {
        $date = $this->sunday->modify('-1 day')->format('Y-m-d');
        return $date < PlanDate::MIN ? null : PlanDate::create($date);
    }

    private function day(int $number) : PlanDate {
        return PlanDate::create($this->sunday->modify("+$number days")->format('Y-m-d'));
    }
}
