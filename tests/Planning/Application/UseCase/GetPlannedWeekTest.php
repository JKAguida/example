<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\GetPlannedWeekRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\PlannedWeekResponseDTO;
use App\Planning\Application\UseCase\GetPlannedWeek;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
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
use App\Planning\Domain\ValueObject\PlanWeek;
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

/** La semana de quien pregunta: siete días, de domingo a sábado, y lo que sigue del sábado anterior. */
#[CoversClass(GetPlannedWeek::class)]
#[CoversClass(GetPlannedWeekRequestDTO::class)]
#[CoversClass(PlannedWeekResponseDTO::class)]
#[CoversClass(PlannedDayResponseDTO::class)]
#[CoversClass(PlannedActivityResponseDTO::class)]
#[CoversClass(AppliedTemplateResponseDTO::class)]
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
#[UsesClass(PlanWeek::class)]
final class GetPlannedWeekTest extends PlannedDayUseCaseTestCase
{
    #[Test]
    public function it_always_has_seven_days_from_sunday_to_saturday(): void
    {
        $week = $this->week('2026-12-16');

        self::assertSame('2026-12-13', $week->start());
        self::assertSame(
            ['2026-12-13', '2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19'],
            array_map(static fn(PlannedDayResponseDTO $d) => $d->date(), $week->days()),
        );
        self::assertSame([], $week->carriedOver());
        self::assertSame([[], []], [$week->days()[3]->templates(), $week->days()[3]->activities()]);
    }

    #[Test]
    public function each_day_has_its_templates_and_its_activities(): void
    {
        $office = $this->applied(self::ANA, '2026-12-13', 'Oficina', 'Trabajar');
        $this->planned(self::ANA, '2026-12-13', 'Cenar', '21:00', '00:00');
        $this->planned(self::ANA, '2026-12-19', 'Dormir', '23:00', '07:00');
        $this->planned(self::ANA, '2026-12-20', 'Ya es otra semana');
        $this->planned(self::BETO, '2026-12-14', 'De Beto');

        $days = $this->week('2026-12-16')->days();

        self::assertSame([['Trabajar', 'Cenar'], [], [], [], [], [], ['Dormir']], array_map(self::titles(...), $days));
        $template = $days[0]->templates()[0];
        self::assertSame([$office->id()->value(), 'Oficina', false], [$template->id(), $template->name(), $template->customized()]);
        [$work, $dinner] = $days[0]->activities();
        self::assertSame($office->id()->value(), $work->templateId());
        self::assertSame([null, null, '21:00', '00:00', 'green', false, null], [$work->start(), $work->end(), $dinner->start(), $dinner->end(), $dinner->color(), $dinner->done(), $dinner->templateId()]);
    }

    /** Del sábado anterior solo sale lo que pasa de medianoche: ni lo que acaba justo a las 00:00 ni lo que no tiene hora. */
    #[Test]
    public function what_goes_on_from_the_saturday_before_is_carried_over(): void
    {
        $id = $this->planned(self::ANA, '2026-12-12', 'Dormir', '23:00', '07:00');
        $this->planned(self::ANA, '2026-12-12', 'Cenar', '21:00', '00:00');
        $this->planned(self::ANA, '2026-12-12', 'Comer', '14:00', '15:00');
        $this->planned(self::ANA, '2026-12-12', 'Comprar pan');
        $this->planned(self::ANA, '2026-12-11', 'Viernes', '23:00', '07:00');

        $week = $this->week('2026-12-13');

        self::assertSame([[$id, 'Dormir', '23:00', '07:00']], array_map(static fn(PlannedActivityResponseDTO $a) => [$a->id(), $a->title(), $a->start(), $a->end()], $week->carriedOver()));
        self::assertSame([], $week->days()[0]->activities());
    }

    #[Test]
    public function the_first_week_that_can_be_planned_has_nothing_before(): void
    {
        $this->planned(self::ANA, PlanDate::MIN, 'El primer día');

        $week = $this->week(PlanDate::MIN);

        self::assertSame([PlanDate::MIN, []], [$week->start(), $week->carriedOver()]);
        self::assertSame(['El primer día'], self::titles($week->days()[0]));
    }

    /** Los días pasados y los retocados conservan la referencia: hacia fuera es como si no hubiera plantilla. */
    #[Test]
    public function a_template_that_no_longer_exists_is_not_shown(): void
    {
        $this->templates->delete($this->applied(self::ANA, '2026-12-14', 'Oficina', 'Trabajar'));

        $day = $this->week('2026-12-14')->days()[1];

        self::assertSame([], $day->templates());
        self::assertSame(['Trabajar'], self::titles($day));
        self::assertNull($day->activities()[0]->templateId());
    }

    #[Test]
    public function a_date_that_does_not_exist_is_client_input(): void
    {
        self::assertInstanceOf(InvalidInputException::class, $this->catchFrom(fn() => $this->week('2026-02-30')));
    }

    private function week(string $date): PlannedWeekResponseDTO
    {
        return (new GetPlannedWeek($this->days, $this->templates))->execute(new GetPlannedWeekRequestDTO(self::ANA, $date));
    }
}
