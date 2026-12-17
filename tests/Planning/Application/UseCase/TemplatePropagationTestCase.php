<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Planning\Domain\ValueObject\TemplateActivityDraft;

/**
 * La misma escena para editar y para borrar: "Oficina" (Trabajar, Comer) aplicada antes de hoy, hoy, mañana y un día
 * retocado, con "Comer" ya hecha hoy, y "Gimnasio" también mañana. Hoy es el 16.
 */
abstract class TemplatePropagationTestCase extends PlannedDayUseCaseTestCase
{
    protected const TODAY = '2026-12-16';
    protected const YESTERDAY = '2026-12-15';
    protected const TOMORROW = '2026-12-17';
    protected const CUSTOMIZED = '2026-12-18';

    protected DayTemplate $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->office = $this->applied(self::ANA, self::YESTERDAY, 'Oficina', 'Trabajar', 'Comer');
        foreach ([self::TODAY, self::TOMORROW, self::CUSTOMIZED] as $date) {
            $this->applyTo($date, $this->office);
        }
        $this->applied(self::ANA, self::TOMORROW, 'Gimnasio', 'Nadar');
        $this->changeDay(self::TODAY, fn($day) => $day->markActivity($this->idOf(self::TODAY, 'Comer'), true));
        $this->changeDay(self::CUSTOMIZED, fn($day) => $day->deleteActivity($this->idOf(self::CUSTOMIZED, 'Comer')));
    }

    /** Trabajar pasa a "Teletrabajo"; Comer se va y entra Leer. */
    protected function editOffice(): void
    {
        $work = array_values(array_filter(
            $this->office->activities()->all(),
            static fn($a) => $a->details()->title()->value() === 'Trabajar',
        ))[0];
        $this->office->update(DayTemplateName::create('Oficina'), [
            new TemplateActivityDraft($work->id(), self::details('Teletrabajo')),
            new TemplateActivityDraft(null, self::details('Leer')),
        ], PlanDate::create(self::TODAY));
        $this->office->pullDomainEvents();
        $this->templates->save($this->office);
    }

    protected function applyTo(string $date, DayTemplate $template): void
    {
        $this->changeDay($date, fn($day) => $day->applyTemplate($template));
    }

    protected function changeDay(string $date, callable $change): void
    {
        $day = $this->day(self::ANA, $date);
        $change($day);
        $this->days->save($day);
    }

    protected function idOf(string $date, string $title): PlannedActivityId
    {
        return PlannedActivityId::fromString($this->activityId(self::ANA, $date, $title));
    }

    /** @return array<string, list<string>> las actividades guardadas de cada día de la escena */
    protected function scene(): array
    {
        $scene = [];
        foreach ([self::YESTERDAY, self::TODAY, self::TOMORROW, self::CUSTOMIZED] as $date) {
            $scene[$date] = $this->storedTitles(self::ANA, $date);
        }

        return $scene;
    }

}
