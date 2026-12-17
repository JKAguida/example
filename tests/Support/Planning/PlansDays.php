<?php

declare(strict_types=1);

namespace Tests\Support\Planning;

use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\TimeSlot;
use Tests\Doubles\Planning\Domain\Repository\InMemoryDayTemplateRepository;
use Tests\Doubles\Planning\Domain\Repository\InMemoryPlannedDayRepository;

/** Días y plantillas guardados en los fakes, para los tests de los casos de uso y de los controllers de "Mi semana". */
trait PlansDays
{
    protected InMemoryPlannedDayRepository $days;
    protected InMemoryDayTemplateRepository $templates;

    protected function withoutAnythingPlanned(): void
    {
        $this->days = new InMemoryPlannedDayRepository();
        $this->templates = new InMemoryDayTemplateRepository();
    }

    /** Añade una actividad suelta al día y devuelve su id. */
    protected function planned(string $owner, string $date, string $title, ?string $start = null, ?string $end = null): string
    {
        $day = $this->day($owner, $date);
        $day->addActivity(self::details($title, $start, $end));
        $this->days->save($day);

        return $this->activityId($owner, $date, $title);
    }

    /** Guarda una plantilla con esas actividades, sin hora, y la aplica al día. Devuelve la plantilla. */
    protected function applied(string $owner, string $date, string $name, string ...$titles): DayTemplate
    {
        $template = DayTemplate::create(DayTemplateId::generate(), OwnerId::fromString($owner), DayTemplateName::create($name), array_map(
            static fn(string $title) => self::details($title),
            array_values($titles),
        ));
        $this->templates->save($template);
        $day = $this->day($owner, $date);
        $day->applyTemplate($template);
        $this->days->save($day);

        return $template;
    }

    protected function day(string $owner, string $date): PlannedDay
    {
        return $this->days->findForUpdate(OwnerId::fromString($owner), PlanDate::create($date));
    }

    protected function activityId(string $owner, string $date, string $title): string
    {
        foreach ($this->day($owner, $date)->activities() as $activity) {
            if ($activity->details()->title()->value() === $title) {
                return $activity->id()->value();
            }
        }
        self::fail("No hay ninguna actividad \"$title\" el $date");
    }

    /** @return list<string> cada actividad guardada, con " ✓" si está hecha */
    protected function storedTitles(string $owner, string $date): array
    {
        return array_map(
            static fn(PlannedActivity $a) => $a->details()->title()->value() . ($a->isDone() ? ' ✓' : ''),
            $this->day($owner, $date)->activities(),
        );
    }

    protected static function details(string $title, ?string $start = null, ?string $end = null): ActivityDetails
    {
        return new ActivityDetails(ActivityTitle::create($title), null, TimeSlot::fromOptional($start, $end), ActivityColor::Green);
    }
}
