<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\ApplyTemplateToDayRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\UseCase\ApplyTemplateToDay;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityOrigin;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\AppliedTemplate;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** Aplicar una plantilla a un día, y volver a aplicarla. Las reglas de la mezcla están en PlannedDayTest. */
#[CoversClass(ApplyTemplateToDay::class)]
#[CoversClass(ApplyTemplateToDayRequestDTO::class)]
#[UsesClass(PlannedDayResponseDTO::class)]
#[UsesClass(PlannedActivityResponseDTO::class)]
#[UsesClass(AppliedTemplateResponseDTO::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(PlannedDay::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(ActivityOrigin::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(AppliedTemplate::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(PlanDate::class)]
#[UsesClass(PlannedActivity::class)]
#[UsesClass(PlannedActivityId::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(DayTemplateNotFoundException::class)]
final class ApplyTemplateToDayTest extends PlannedDayUseCaseTestCase
{
    #[Test]
    public function a_day_takes_two_templates_and_keeps_its_own_activities(): void
    {
        $office = $this->applied(self::ANA, '2026-12-01', 'Oficina', 'Trabajar')->id()->value();
        $gym = $this->applied(self::ANA, '2026-12-01', 'Gimnasio', 'Nadar')->id()->value();
        $this->planned(self::ANA, self::DAY, 'Comprar pan');

        $this->apply($office);
        $day = $this->apply($gym);

        self::assertSame(['Comprar pan', 'Nadar', 'Trabajar'], $this->storedTitles(self::ANA, self::DAY));
        self::assertSame([self::DAY, ['Comprar pan', 'Nadar', 'Trabajar']], [$day->date(), self::titles($day)]);
        self::assertSame([null, $gym, $office], array_map(static fn(PlannedActivityResponseDTO $a) => $a->templateId(), $day->activities()));
        $names = array_map(static fn(AppliedTemplateResponseDTO $t) => $t->name(), $day->templates());
        sort($names);
        self::assertSame(['Gimnasio', 'Oficina'], $names);
        // Con beginReadingLatest(): lo que otra petición cambie en el día entre los dos bloqueos no se pierde.
        self::assertSame(['beginReadingLatest', 'commit', 'beginReadingLatest', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function applying_it_again_replaces_what_was_changed_and_keeps_what_is_done(): void
    {
        $office = $this->applied(self::ANA, self::DAY, 'Oficina', 'Comer', 'Trabajar');
        $day = $this->day(self::ANA, self::DAY);
        $day->markActivity(PlannedActivityId::fromString($this->activityId(self::ANA, self::DAY, 'Comer')), true);
        $day->editActivity(PlannedActivityId::fromString($this->activityId(self::ANA, self::DAY, 'Trabajar')), self::details('Descansar'));
        $this->days->save($day);

        $answer = $this->apply($office->id()->value());

        self::assertSame(['Comer ✓', 'Trabajar'], $this->storedTitles(self::ANA, self::DAY));
        self::assertCount(1, $answer->templates());
        self::assertFalse($answer->templates()[0]->customized());
    }

    #[Test]
    public function a_day_that_would_go_over_the_limit_is_rejected_and_rolled_back(): void
    {
        $office = $this->applied(self::ANA, '2026-12-01', 'Oficina', 'Comer', 'Trabajar')->id()->value();
        for ($i = 1; $i <= 99; $i++) {
            $this->planned(self::ANA, self::DAY, "Actividad $i");
        }

        self::assertInstanceOf(InvalidInputException::class, $this->catchFrom(fn() => $this->apply($office)));
        self::assertSame(['beginReadingLatest', 'rollback'], $this->transaction->calls());
        self::assertCount(99, $this->storedTitles(self::ANA, self::DAY));
    }

    /** De otra persona (IDOR), que no existe o con el id mal escrito: las tres son "no existe". */
    #[Test]
    public function a_template_that_is_not_of_the_owner_is_not_found(): void
    {
        $ofBeto = $this->applied(self::BETO, self::DAY, 'De Beto', 'Pasear')->id()->value();

        foreach ([$ofBeto, self::UNKNOWN] as $templateId) {
            self::assertInstanceOf(DayTemplateNotFoundException::class, $this->catchFrom(fn() => $this->apply($templateId)));
        }
        self::assertSame(['beginReadingLatest', 'rollback', 'beginReadingLatest', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->storedTitles(self::ANA, self::DAY));
        self::assertSame(['Pasear'], $this->storedTitles(self::BETO, self::DAY));

        self::assertInstanceOf(DayTemplateNotFoundException::class, $this->catchFrom(fn() => $this->apply('no-es-un-uuid')));
        self::assertCount(4, $this->transaction->calls(), 'El id mal escrito no llega a abrir la transacción');
    }

    #[Test]
    public function an_impossible_date_is_client_input_even_with_a_malformed_id(): void
    {
        self::assertInstanceOf(InvalidInputException::class, $this->catchFrom(fn() => $this->apply('no-es-un-uuid', '2026-02-30')));
        self::assertSame([], $this->transaction->calls());
    }

    private function apply(string $templateId, string $date = self::DAY): PlannedDayResponseDTO
    {
        return (new ApplyTemplateToDay($this->days, $this->templates, $this->transaction))->execute(new ApplyTemplateToDayRequestDTO(self::ANA, $date, $templateId));
    }
}
