<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\CreatePlannedActivityRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Application\UseCase\CreatePlannedActivity;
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
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** Añadir una actividad suelta a un día. */
#[CoversClass(CreatePlannedActivity::class)]
#[CoversClass(CreatePlannedActivityRequestDTO::class)]
#[UsesClass(PlannedDayResponseDTO::class)]
#[UsesClass(PlannedActivityResponseDTO::class)]
#[UsesClass(AppliedTemplateResponseDTO::class)]
#[UsesClass(ActivityRequestDTO::class)]
#[UsesClass(ActivityDetailsFromRequest::class)]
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
final class CreatePlannedActivityTest extends PlannedDayUseCaseTestCase
{
    #[Test]
    public function it_adds_the_activity_and_returns_the_whole_day(): void
    {
        $this->applied(self::ANA, self::DAY, 'Oficina', 'Trabajar');

        $day = $this->create(self::DAY, new ActivityRequestDTO(' Dormir ', 'Sin pantallas', '23:00', '07:00', 'blue'));

        self::assertSame(['Trabajar', 'Dormir'], $this->storedTitles(self::ANA, self::DAY));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertSame([self::DAY, ['Trabajar', 'Dormir']], [$day->date(), self::titles($day)]);
        $sleep = $day->activities()[1];
        self::assertSame(
            [$this->activityId(self::ANA, self::DAY, 'Dormir'), 'Sin pantallas', '23:00', '07:00', 'blue', false, null],
            [$sleep->id(), $sleep->notes(), $sleep->start(), $sleep->end(), $sleep->color(), $sleep->done(), $sleep->templateId()],
        );
        self::assertSame(['Oficina', false], [$day->templates()[0]->name(), $day->templates()[0]->customized()]);
    }

    #[Test]
    #[DataProvider('invalidData')]
    public function invalid_data_is_rejected_before_the_transaction(string $date, ActivityRequestDTO $activity): void
    {
        self::assertInstanceOf(InvalidInputException::class, $this->catchFrom(fn() => $this->create($date, $activity)));
        self::assertSame([], $this->transaction->calls());
    }

    /** @return array<string, array{string, ActivityRequestDTO}> */
    public static function invalidData(): array
    {
        return [
            'un día que no existe' => ['2026-02-30', new ActivityRequestDTO('Comer', null, null, null, 'red')],
            'título vacío'         => [self::DAY, new ActivityRequestDTO(' ', null, null, null, 'red')],
            'solo inicio'          => [self::DAY, new ActivityRequestDTO('Comer', null, '14:00', null, 'red')],
            'inicio y fin iguales' => [self::DAY, new ActivityRequestDTO('Comer', null, '14:00', '14:00', 'red')],
            'color desconocido'    => [self::DAY, new ActivityRequestDTO('Comer', null, null, null, 'pink')],
        ];
    }

    #[Test]
    public function the_101st_activity_is_rejected_and_rolled_back(): void
    {
        for ($i = 1; $i <= 100; $i++) {
            $this->planned(self::ANA, self::DAY, "Actividad $i");
        }

        $thrown = $this->catchFrom(fn() => $this->create(self::DAY, new ActivityRequestDTO('La 101', null, null, null, 'red')));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertCount(100, $this->storedTitles(self::ANA, self::DAY));
    }

    private function create(string $date, ActivityRequestDTO $activity): PlannedDayResponseDTO
    {
        return (new CreatePlannedActivity($this->days, $this->templates, $this->transaction))->execute(new CreatePlannedActivityRequestDTO(self::ANA, $date, $activity));
    }
}
