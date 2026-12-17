<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\DeletePlannedActivityRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\UseCase\DeletePlannedActivity;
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

/** Borrar una actividad de un día. Si vino de una plantilla, esa plantilla queda retocada en ese día. */
#[CoversClass(DeletePlannedActivity::class)]
#[CoversClass(DeletePlannedActivityRequestDTO::class)]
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
#[UsesClass(PlannedActivityNotFoundException::class)]
final class DeletePlannedActivityTest extends PlannedDayUseCaseTestCase
{
    #[Test]
    public function it_deletes_only_that_one_and_customizes_its_template_that_day(): void
    {
        $this->applied(self::ANA, self::DAY, 'Oficina', 'Trabajar', 'Comer');
        $this->planned(self::ANA, self::DAY, 'Comprar pan');

        $day = $this->delete(self::ANA, self::DAY, $this->activityId(self::ANA, self::DAY, 'Comer'));

        self::assertSame(['Comprar pan', 'Trabajar'], $this->storedTitles(self::ANA, self::DAY));
        self::assertSame(['Comprar pan', 'Trabajar'], self::titles($day));
        self::assertTrue($day->templates()[0]->customized());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /**
     * De otra persona (IDOR), de otro día, que no existe o con el id mal escrito: las cuatro son "no está en ese día".
     */
    #[Test]
    public function an_activity_that_is_not_in_that_day_of_the_owner_is_not_found(): void
    {
        $id = $this->planned(self::ANA, self::DAY, 'De Ana');

        foreach ([[self::BETO, self::DAY, $id], [self::ANA, '2026-12-17', $id], [self::ANA, self::DAY, self::UNKNOWN]] as [$owner, $date, $activityId]) {
            self::assertInstanceOf(PlannedActivityNotFoundException::class, $this->catchFrom(fn() => $this->delete($owner, $date, $activityId)));
        }
        self::assertSame(['begin', 'rollback', 'begin', 'rollback', 'begin', 'rollback'], $this->transaction->calls());
        self::assertSame(['De Ana'], $this->storedTitles(self::ANA, self::DAY));

        [$owner, $date, $activityId] = [self::ANA, self::DAY, 'no-es-un-uuid'];
        self::assertInstanceOf(PlannedActivityNotFoundException::class, $this->catchFrom(fn() => $this->delete($owner, $date, $activityId)));
        self::assertCount(6, $this->transaction->calls(), 'El id mal escrito no llega a abrir la transacción');
    }

    #[Test]
    public function an_impossible_date_is_client_input_even_with_a_malformed_id(): void
    {
        [$owner, $date, $activityId] = [self::ANA, '2026-02-30', 'no-es-un-uuid'];

        self::assertInstanceOf(InvalidInputException::class, $this->catchFrom(fn() => $this->delete($owner, $date, $activityId)));
        self::assertSame([], $this->transaction->calls());
    }

    private function delete(string $owner, string $date, string $id): PlannedDayResponseDTO
    {
        return (new DeletePlannedActivity($this->days, $this->templates, $this->transaction))->execute(new DeletePlannedActivityRequestDTO($owner, $date, $id));
    }
}
