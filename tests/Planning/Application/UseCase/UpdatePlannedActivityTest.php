<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\UpdatePlannedActivityRequestDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Application\UseCase\UpdatePlannedActivity;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Exception\PlannedActivityNotFoundException;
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

/** Cambiar una actividad de un día. Si vino de una plantilla, esa plantilla queda retocada en ese día. */
#[CoversClass(UpdatePlannedActivity::class)]
#[CoversClass(UpdatePlannedActivityRequestDTO::class)]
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
#[UsesClass(PlannedActivityNotFoundException::class)]
final class UpdatePlannedActivityTest extends PlannedDayUseCaseTestCase
{
    #[Test]
    public function it_changes_the_activity_and_customizes_its_template_that_day(): void
    {
        $this->applied(self::ANA, self::DAY, 'Oficina', 'Trabajar', 'Comer');
        $id = $this->activityId(self::ANA, self::DAY, 'Comer');

        $day = $this->update(self::ANA, self::DAY, $id, new ActivityRequestDTO('Comer fuera', 'Con Beto', '14:00', '16:00', 'orange'));

        self::assertSame(['Trabajar', 'Comer fuera'], $this->storedTitles(self::ANA, self::DAY));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        $changed = $day->activities()[1];
        self::assertSame([$id, 'Comer fuera', 'Con Beto', '14:00', '16:00', 'orange'], [$changed->id(), $changed->title(), $changed->notes(), $changed->start(), $changed->end(), $changed->color()]);
        self::assertTrue($day->templates()[0]->customized());
    }

    /**
     * De otra persona (IDOR), de otro día, que no existe o con el id mal escrito: las cuatro son "no está en ese día".
     */
    #[Test]
    public function an_activity_that_is_not_in_that_day_of_the_owner_is_not_found(): void
    {
        $id = $this->planned(self::ANA, self::DAY, 'De Ana');

        foreach ([[self::BETO, self::DAY, $id], [self::ANA, '2026-12-17', $id], [self::ANA, self::DAY, self::UNKNOWN]] as [$owner, $date, $activityId]) {
            self::assertInstanceOf(PlannedActivityNotFoundException::class, $this->catchFrom(fn() => $this->update($owner, $date, $activityId, new ActivityRequestDTO('Robada', null, null, null, 'red'))));
        }
        self::assertSame(['begin', 'rollback', 'begin', 'rollback', 'begin', 'rollback'], $this->transaction->calls());
        self::assertSame(['De Ana'], $this->storedTitles(self::ANA, self::DAY));

        [$owner, $date, $activityId] = [self::ANA, self::DAY, 'no-es-un-uuid'];
        self::assertInstanceOf(PlannedActivityNotFoundException::class, $this->catchFrom(fn() => $this->update($owner, $date, $activityId, new ActivityRequestDTO('Robada', null, null, null, 'red'))));
        self::assertCount(6, $this->transaction->calls(), 'El id mal escrito no llega a abrir la transacción');
    }

    #[Test]
    public function an_impossible_date_is_client_input_even_with_a_malformed_id(): void
    {
        [$owner, $date, $activityId] = [self::ANA, '2026-02-30', 'no-es-un-uuid'];

        self::assertInstanceOf(InvalidInputException::class, $this->catchFrom(fn() => $this->update($owner, $date, $activityId, new ActivityRequestDTO('Robada', null, null, null, 'red'))));
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function invalid_data_is_client_input_even_with_a_malformed_id(): void
    {
        $thrown = $this->catchFrom(fn() => $this->update(self::ANA, self::DAY, 'no-es-un-uuid', new ActivityRequestDTO('', null, null, null, 'red')));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
    }

    private function update(string $owner, string $date, string $id, ActivityRequestDTO $activity): PlannedDayResponseDTO
    {
        return (new UpdatePlannedActivity($this->days, $this->templates, $this->transaction))->execute(new UpdatePlannedActivityRequestDTO($owner, $date, $id, $activity));
    }
}
