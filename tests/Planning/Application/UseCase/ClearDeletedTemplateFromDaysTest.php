<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\ClearDeletedTemplateFromDaysRequestDTO;
use App\Planning\Application\UseCase\ClearDeletedTemplateFromDays;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Events\DayTemplateDeleted;
use App\Planning\Domain\Events\DayTemplateUpdated;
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
use App\Planning\Domain\ValueObject\TemplateActivityDraft;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** Quitar una plantilla borrada de los días que la usaban, de hoy en adelante. */
#[CoversClass(ClearDeletedTemplateFromDays::class)]
#[CoversClass(ClearDeletedTemplateFromDaysRequestDTO::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(PlannedDay::class)]
#[UsesClass(DayTemplateUpdated::class)]
#[UsesClass(DayTemplateDeleted::class)]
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
#[UsesClass(TemplateActivityDraft::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
final class ClearDeletedTemplateFromDaysTest extends TemplatePropagationTestCase
{
    #[Test]
    public function today_and_the_next_days_lose_what_is_pending_and_keep_what_is_done(): void
    {
        $this->templates->delete($this->office);

        $this->clear(self::TODAY);

        self::assertSame([
            self::YESTERDAY  => ['Comer', 'Trabajar'],
            self::TODAY      => ['Comer ✓'],
            self::TOMORROW   => ['Nadar'],
            self::CUSTOMIZED => ['Trabajar'],
        ], $this->scene());
        self::assertSame([], array_filter(
            $this->day(self::ANA, self::TODAY)->activities(),
            fn($a) => $a->origin() !== null,
        ), 'lo hecho queda como suelto');
        self::assertCount(1, $this->day(self::ANA, self::TOMORROW)->templates(), 'Gimnasio sigue');
        self::assertSame(['beginReadingLatest', 'commit'], $this->transaction->calls());
    }

    private function clear(string $today): void
    {
        (new ClearDeletedTemplateFromDays($this->days, $this->transaction))
            ->execute(new ClearDeletedTemplateFromDaysRequestDTO(self::ANA, $this->office->id()->value(), $today));
    }
}
