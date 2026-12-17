<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\SyncDaysWithTemplateRequestDTO;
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
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** Llevar una plantilla editada a los días que la usan, de hoy en adelante. */
#[CoversClass(SyncDaysWithTemplate::class)]
#[CoversClass(SyncDaysWithTemplateRequestDTO::class)]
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
final class SyncDaysWithTemplateTest extends TemplatePropagationTestCase
{
    #[Test]
    public function today_and_the_next_days_follow_the_template_and_what_is_done_stays(): void
    {
        $this->editOffice();

        $this->sync(self::TODAY);

        self::assertSame([
            self::YESTERDAY  => ['Comer', 'Trabajar'],
            self::TODAY      => ['Comer ✓', 'Leer', 'Teletrabajo'],
            self::TOMORROW   => ['Leer', 'Nadar', 'Teletrabajo'],
            self::CUSTOMIZED => ['Trabajar'],
        ], $this->scene());
        self::assertSame(['beginReadingLatest', 'commit'], $this->transaction->calls());
    }

    /** "Hoy" es el de la persona, que llega en el evento: si allí todavía es ayer, ayer también se actualiza. */
    #[Test]
    public function today_is_the_one_of_the_event(): void
    {
        $this->editOffice();

        $this->sync(self::YESTERDAY);

        self::assertSame(['Leer', 'Teletrabajo'], $this->storedTitles(self::ANA, self::YESTERDAY));
    }

    /** Una pendiente que sigue en la plantilla conserva su id: una página abierta antes del cambio todavía puede marcarla. */
    #[Test]
    public function a_pending_activity_keeps_its_id(): void
    {
        $before = $this->idOf(self::TOMORROW, 'Trabajar');
        $this->editOffice();

        $this->sync(self::TODAY);

        self::assertTrue($before->equals($this->idOf(self::TOMORROW, 'Teletrabajo')));
    }

    /** Se borró antes de que llegara el listener: no hay nada que llevar, y del resto se encarga el del borrado. */
    #[Test]
    public function a_template_deleted_meanwhile_changes_nothing(): void
    {
        $before = $this->scene();
        $this->templates->delete($this->office);

        $this->sync(self::TODAY);

        self::assertSame($before, $this->scene());
        self::assertSame(['beginReadingLatest', 'commit'], $this->transaction->calls());
    }

    /** Lo arma el servidor: un valor que no vale no es culpa del cliente. */
    #[Test]
    public function a_malformed_event_is_our_own_failure(): void
    {
        $thrown = $this->catchFrom(fn() => (new SyncDaysWithTemplate($this->templates, $this->days, $this->transaction))
            ->execute(new SyncDaysWithTemplateRequestDTO(self::ANA, $this->office->id()->value(), '2026-02-30')));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    private function sync(string $today): void
    {
        (new SyncDaysWithTemplate($this->templates, $this->days, $this->transaction))
            ->execute(new SyncDaysWithTemplateRequestDTO(self::ANA, $this->office->id()->value(), $today));
    }
}
