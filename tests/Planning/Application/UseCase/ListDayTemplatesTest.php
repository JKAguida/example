<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\DTO\TemplateActivityResponseDTO;
use App\Planning\Application\UseCase\ListDayTemplates;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** Las plantillas de quien pregunta, por nombre y con sus actividades. */
#[CoversClass(ListDayTemplates::class)]
#[CoversClass(DayTemplateResponseDTO::class)]
#[CoversClass(TemplateActivityResponseDTO::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
final class ListDayTemplatesTest extends DayTemplateUseCaseTestCase
{
    #[Test]
    public function it_returns_only_the_templates_of_the_owner_by_name(): void
    {
        $oficina = $this->store(self::ANA, 'oficina', ['Trabajar', 'Comer']);
        $casa = $this->store(self::ANA, 'Casa', ['Limpiar']);
        $this->store(self::BETO, 'Campo', ['Pasear']);

        $templates = (new ListDayTemplates($this->templates))->execute(self::ANA);

        self::assertSame([[$casa, 'Casa'], [$oficina, 'oficina']], array_map(static fn(DayTemplateResponseDTO $t) => [$t->id(), $t->name()], $templates));
        self::assertSame(['Comer', 'Trabajar'], array_map(static fn(TemplateActivityResponseDTO $a) => $a->title(), $templates[1]->activities()));
    }

    #[Test]
    public function without_templates_the_list_is_empty(): void
    {
        self::assertSame([], (new ListDayTemplates($this->templates))->execute(self::ANA));
    }
}
