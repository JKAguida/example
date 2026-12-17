<?php

declare(strict_types=1);

namespace Tests\Doubles\Planning\Domain\Repository;

use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\AppliedTemplate;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;

/**
 * Fake: un repositorio de días que funciona de verdad, en memoria. Guarda y devuelve copias, así que cambiar un día sin
 * guardarlo no cambia lo guardado.
 *
 * No bloquea: "ForUpdate" aquí es una lectura normal. Que otra petición espere lo prueba PlannedDayRepositoryTest contra
 * MySQL.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryPlannedDayRepository implements PlannedDayRepositoryInterface
{
    /** @var array<string, PlannedDay> por dueño y fecha */
    private array $days = [];

    public function findForUpdate(OwnerId $ownerId, PlanDate $date): PlannedDay
    {
        $stored = $this->days[self::key($ownerId, $date)] ?? null;

        return $stored === null ? PlannedDay::create($ownerId, $date) : self::copy($stored);
    }

    public function findBetween(OwnerId $ownerId, PlanDate $from, PlanDate $to): array
    {
        $found = array_values(array_filter($this->days, static fn(PlannedDay $d) => $d->ownerId()->equals($ownerId)
            && $d->date()->value() >= $from->value()
            && $d->date()->value() <= $to->value()
            && ($d->templates() !== [] || $d->activities() !== [])));
        usort($found, static fn(PlannedDay $a, PlannedDay $b): int => $a->date()->value() <=> $b->date()->value());

        return array_map(self::copy(...), $found);
    }

    public function datesUsingTemplateFrom(OwnerId $ownerId, DayTemplateId $templateId, PlanDate $from): array
    {
        $dates = [];
        foreach ($this->days as $day) {
            $applied = array_filter($day->templates(), static fn(AppliedTemplate $t) => $t->templateId()->equals($templateId));
            if ($applied !== [] && $day->ownerId()->equals($ownerId) && $day->date()->value() >= $from->value()) {
                $dates[] = $day->date();
            }
        }
        usort($dates, static fn(PlanDate $a, PlanDate $b): int => $a->value() <=> $b->value());

        return $dates;
    }

    public function save(PlannedDay $day): void
    {
        $this->days[self::key($day->ownerId(), $day->date())] = self::copy($day);
    }

    private static function key(OwnerId $ownerId, PlanDate $date): string
    {
        return $ownerId->value() . ' ' . $date->value();
    }

    private static function copy(PlannedDay $day): PlannedDay
    {
        return PlannedDay::reconstitute($day->ownerId(), $day->date(), $day->templates(), $day->activities());
    }
}
