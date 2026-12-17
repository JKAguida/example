<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\Entity;

use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Events\DayTemplateDeleted;
use App\Planning\Domain\Events\DayTemplateUpdated;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityDraft;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Una plantilla de día: dueña de sus actividades, que se cambian editándola entera. Al editarla o borrarla anota un
 * evento con el dueño, su id y qué día es hoy para la persona, para que los días que la usan se actualicen.
 */
#[CoversClass(DayTemplate::class)]
#[CoversClass(DayTemplateUpdated::class)]
#[CoversClass(DayTemplateDeleted::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(PlanDate::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityDraft::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(UUIDv7::class)]
final class DayTemplateTest extends TestCase
{
    private const TEMPLATE = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const ACTIVITY = '019aff3e-7c3d-7e4f-8a51-000000000001';
    private const TODAY = '2026-12-16';

    #[Test]
    public function a_new_template_keeps_what_it_was_created_with_and_announces_nothing(): void
    {
        $template = DayTemplate::create(
            DayTemplateId::fromString(self::TEMPLATE),
            OwnerId::fromString(self::ANA),
            DayTemplateName::create('Día de oficina'),
            [self::details('Trabajar')],
        );

        self::assertSame(self::TEMPLATE, $template->id()->value());
        self::assertSame(self::ANA, $template->ownerId()->value());
        self::assertSame('Día de oficina', $template->name()->value());
        self::assertSame(['Trabajar'], self::titles($template));
        self::assertSame([], $template->pullDomainEvents());
    }

    #[Test]
    public function update_replaces_the_name_and_the_whole_list_but_not_the_id_or_the_owner(): void
    {
        $template = self::stored();

        $template->update(DayTemplateName::create('Día en casa'), [self::draft(self::ACTIVITY, 'Descansar'), self::draft(null, 'Leer')], PlanDate::create(self::TODAY));

        self::assertSame('Día en casa', $template->name()->value());
        self::assertSame(['Descansar', 'Leer'], self::titles($template));
        self::assertSame(self::ACTIVITY, $template->activities()->all()[0]->id()->value());
        self::assertSame(self::TEMPLATE, $template->id()->value());
        self::assertSame(self::ANA, $template->ownerId()->value());
    }

    #[Test]
    public function update_announces_it_with_the_owner_the_id_and_the_local_date(): void
    {
        $template = self::stored();
        $template->update(DayTemplateName::create('Día en casa'), [self::draft(null, 'Leer')], PlanDate::create(self::TODAY));

        $events = $template->pullDomainEvents();

        self::assertCount(1, $events);
        self::assertInstanceOf(DayTemplateUpdated::class, $events[0]);
        self::assertSame(self::ANA, $events[0]->ownerId()->value());
        self::assertSame(self::TEMPLATE, $events[0]->templateId()->value());
        self::assertSame(self::TODAY, $events[0]->today()->value());
        self::assertNotSame('', $events[0]->eventId());
        self::assertEqualsWithDelta(time(), $events[0]->occurredAt()->getTimestamp(), 5);
        self::assertSame([], $template->pullDomainEvents(), 'Los eventos se entregan una sola vez');
    }

    /** Si los días no llegaron a actualizarse, guardarla otra vez tal cual es la forma de repetirlo. */
    #[Test]
    public function saving_it_again_without_changes_announces_it_too(): void
    {
        $template = self::stored();

        $template->update(DayTemplateName::create('Día de oficina'), [self::draft(self::ACTIVITY, 'Trabajar')], PlanDate::create(self::TODAY));

        self::assertCount(1, $template->pullDomainEvents());
    }

    #[Test]
    public function an_update_that_is_rejected_changes_nothing_and_announces_nothing(): void
    {
        $template = self::stored();
        try {
            $template->update(DayTemplateName::create('Otro nombre'), [], PlanDate::create(self::TODAY));
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException) {
            self::assertSame('Día de oficina', $template->name()->value());
            self::assertSame(['Trabajar'], self::titles($template));
            self::assertSame([], $template->pullDomainEvents());
        }
    }

    #[Test]
    public function delete_announces_it_with_the_owner_the_id_and_the_local_date(): void
    {
        $template = self::stored();
        $template->delete(PlanDate::create(self::TODAY));

        $events = $template->pullDomainEvents();

        self::assertCount(1, $events);
        self::assertInstanceOf(DayTemplateDeleted::class, $events[0]);
        self::assertSame(self::ANA, $events[0]->ownerId()->value());
        self::assertSame(self::TEMPLATE, $events[0]->templateId()->value());
        self::assertSame(self::TODAY, $events[0]->today()->value());
        self::assertNotSame('', $events[0]->eventId());
        self::assertEqualsWithDelta(time(), $events[0]->occurredAt()->getTimestamp(), 5);
    }

    private static function stored(): DayTemplate
    {
        return DayTemplate::reconstitute(
            DayTemplateId::fromString(self::TEMPLATE),
            OwnerId::fromString(self::ANA),
            DayTemplateName::create('Día de oficina'),
            TemplateActivities::fromStored([new TemplateActivity(TemplateActivityId::fromString(self::ACTIVITY), self::details('Trabajar'))]),
        );
    }

    private static function details(string $title): ActivityDetails
    {
        return new ActivityDetails(ActivityTitle::create($title), null, null, ActivityColor::Blue);
    }

    private static function draft(?string $id, string $title): TemplateActivityDraft
    {
        return new TemplateActivityDraft($id === null ? null : TemplateActivityId::fromString($id), self::details($title));
    }

    /** @return list<string> */
    private static function titles(DayTemplate $template): array
    {
        return array_map(static fn(TemplateActivity $a) => $a->details()->title()->value(), $template->activities()->all());
    }
}
