<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\RemoveTemplateFromDayRequestDTO;
use App\Planning\Application\UseCase\RemoveTemplateFromDay;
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

/** Quitar una plantilla de un día. */
#[CoversClass(RemoveTemplateFromDay::class)]
#[CoversClass(RemoveTemplateFromDayRequestDTO::class)]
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
final class RemoveTemplateFromDayTest extends PlannedDayUseCaseTestCase
{
    #[Test]
    public function it_keeps_the_loose_ones_the_other_template_and_what_is_done(): void
    {
        $office = $this->applied(self::ANA, self::DAY, 'Oficina', 'Comer', 'Trabajar')->id()->value();
        $this->applied(self::ANA, self::DAY, 'Gimnasio', 'Nadar');
        $this->planned(self::ANA, self::DAY, 'Comprar pan');
        $day = $this->day(self::ANA, self::DAY);
        $day->markActivity(PlannedActivityId::fromString($this->activityId(self::ANA, self::DAY, 'Comer')), true);
        $this->days->save($day);

        $answer = $this->remove($office);

        self::assertSame(['Comer ✓', 'Comprar pan', 'Nadar'], $this->storedTitles(self::ANA, self::DAY));
        self::assertSame(['Comer', 'Comprar pan', 'Nadar'], self::titles($answer));
        self::assertNull($answer->activities()[0]->templateId(), 'lo hecho queda como suelto');
        self::assertSame(['Gimnasio'], array_map(static fn(AppliedTemplateResponseDTO $t) => $t->name(), $answer->templates()));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** Por ejemplo, la quitó antes otra pestaña. */
    #[Test]
    public function removing_one_that_is_not_applied_changes_nothing(): void
    {
        $office = $this->applied(self::ANA, '2026-12-01', 'Oficina', 'Trabajar')->id()->value();
        $this->planned(self::ANA, self::DAY, 'Comprar pan');

        self::assertSame(['Comprar pan'], self::titles($this->remove($office)));
        self::assertSame(['Trabajar'], $this->storedTitles(self::ANA, '2026-12-01'), 'los demás días no se tocan');
    }

    /** De otra persona (IDOR), que no existe o con el id mal escrito: las tres son "no existe". */
    #[Test]
    public function a_template_that_is_not_of_the_owner_is_not_found(): void
    {
        $ofBeto = $this->applied(self::BETO, self::DAY, 'De Beto', 'Pasear')->id()->value();

        foreach ([$ofBeto, self::UNKNOWN] as $templateId) {
            self::assertInstanceOf(DayTemplateNotFoundException::class, $this->catchFrom(fn() => $this->remove($templateId)));
        }
        self::assertSame(['begin', 'rollback', 'begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->storedTitles(self::ANA, self::DAY));
        self::assertSame(['Pasear'], $this->storedTitles(self::BETO, self::DAY));

        self::assertInstanceOf(DayTemplateNotFoundException::class, $this->catchFrom(fn() => $this->remove('no-es-un-uuid')));
        self::assertCount(4, $this->transaction->calls(), 'El id mal escrito no llega a abrir la transacción');
    }

    #[Test]
    public function an_impossible_date_is_client_input_even_with_a_malformed_id(): void
    {
        self::assertInstanceOf(InvalidInputException::class, $this->catchFrom(fn() => $this->remove('no-es-un-uuid', '2026-02-30')));
        self::assertSame([], $this->transaction->calls());
    }

    private function remove(string $templateId, string $date = self::DAY): PlannedDayResponseDTO
    {
        return (new RemoveTemplateFromDay($this->days, $this->templates, $this->transaction))->execute(new RemoveTemplateFromDayRequestDTO(self::ANA, $date, $templateId));
    }
}
