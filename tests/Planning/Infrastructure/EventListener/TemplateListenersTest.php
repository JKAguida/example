<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\EventListener;

use App\Planning\Application\DTO\ClearDeletedTemplateFromDaysRequestDTO;
use App\Planning\Application\DTO\SyncDaysWithTemplateRequestDTO;
use App\Planning\Application\UseCase\ClearDeletedTemplateFromDays;
use App\Planning\Application\UseCase\SyncDaysWithTemplate;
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
use App\Planning\Infrastructure\EventListener\ClearDaysOnTemplateDeleted;
use App\Planning\Infrastructure\EventListener\SyncDaysOnTemplateUpdated;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Planning\Application\UseCase\TemplatePropagationTestCase;

/** Cada listener pasa su evento al caso de uso, con el dueño, la plantilla y el "hoy" que trae, y no hace caso de los demás. */
#[CoversClass(SyncDaysOnTemplateUpdated::class)]
#[CoversClass(ClearDaysOnTemplateDeleted::class)]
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
#[UsesClass(SyncDaysWithTemplate::class)]
#[UsesClass(ClearDeletedTemplateFromDays::class)]
#[UsesClass(SyncDaysWithTemplateRequestDTO::class)]
#[UsesClass(ClearDeletedTemplateFromDaysRequestDTO::class)]
final class TemplateListenersTest extends TemplatePropagationTestCase
{
    #[Test]
    public function the_update_brings_the_template_to_the_days_from_the_today_of_the_event(): void
    {
        $this->editOffice();

        $this->syncListener()->handle(DayTemplateUpdated::create($this->office->ownerId(), $this->office->id(), PlanDate::create(self::TOMORROW)));

        self::assertSame(['Comer ✓', 'Trabajar'], $this->storedTitles(self::ANA, self::TODAY), 'antes del hoy del evento');
        self::assertSame(['Leer', 'Nadar', 'Teletrabajo'], $this->storedTitles(self::ANA, self::TOMORROW));
    }

    #[Test]
    public function the_deletion_clears_the_days_from_the_today_of_the_event(): void
    {
        $this->templates->delete($this->office);

        $this->clearListener()->handle(DayTemplateDeleted::create($this->office->ownerId(), $this->office->id(), PlanDate::create(self::TOMORROW)));

        self::assertSame(['Comer ✓', 'Trabajar'], $this->storedTitles(self::ANA, self::TODAY));
        self::assertSame(['Nadar'], $this->storedTitles(self::ANA, self::TOMORROW));
    }

    #[Test]
    public function each_one_ignores_the_event_of_the_other(): void
    {
        $before = $this->scene();
        $today = PlanDate::create(self::TODAY);
        $this->templates->delete($this->office);

        $this->syncListener()->handle(DayTemplateDeleted::create($this->office->ownerId(), $this->office->id(), $today));
        $this->clearListener()->handle(DayTemplateUpdated::create($this->office->ownerId(), $this->office->id(), $today));

        self::assertSame($before, $this->scene());
        self::assertSame([], $this->transaction->calls());
    }

    private function syncListener(): SyncDaysOnTemplateUpdated
    {
        return new SyncDaysOnTemplateUpdated(new SyncDaysWithTemplate($this->templates, $this->days, $this->transaction));
    }

    private function clearListener(): ClearDaysOnTemplateDeleted
    {
        return new ClearDaysOnTemplateDeleted(new ClearDeletedTemplateFromDays($this->days, $this->transaction));
    }
}
