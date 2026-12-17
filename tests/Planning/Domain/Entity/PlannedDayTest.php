<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\Entity;

use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Exception\PlannedActivityNotFoundException;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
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
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use Closure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Un día planificado: copias de las actividades de sus plantillas y actividades sueltas. Lo hecho no lo toca ninguna
 * plantilla, y retocar a mano una actividad separa a la suya, y solo a ella, en ese día.
 *
 * Cada día se describe con una línea por actividad: "título [plantilla]" o "título [-]" si es suelta, con " ✓" si está
 * hecha; y con una por plantilla: "oficina", o "oficina*" si está retocada.
 */
#[CoversClass(PlannedDay::class)]
#[CoversClass(PlannedActivity::class)]
#[CoversClass(AppliedTemplate::class)]
#[CoversClass(ActivityOrigin::class)]
#[CoversClass(PlannedActivityNotFoundException::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(PlanDate::class)]
#[UsesClass(PlannedActivityId::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
final class PlannedDayTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OFFICE = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    private const GYM = '019aff3e-7c3d-7e4f-8a51-0000000000a2';
    private const NAMES = [self::OFFICE => 'oficina', self::GYM => 'gimnasio'];
    // Las actividades de las plantillas
    private const WORK = '019aff3e-7c3d-7e4f-8a51-000000000001';
    private const LUNCH = '019aff3e-7c3d-7e4f-8a51-000000000002';
    private const SWIM = '019aff3e-7c3d-7e4f-8a51-000000000003';
    private const CALL = '019aff3e-7c3d-7e4f-8a51-000000000004';

    #[Test]
    public function a_new_day_is_empty(): void
    {
        $day = self::day();

        self::assertSame([self::ANA, '2026-12-16'], [$day->ownerId()->value(), $day->date()->value()]);
        self::assertSame([], $day->templates());
        self::assertSame([], $day->activities());
    }

    // ---- Aplicar ----

    #[Test]
    public function applying_a_template_copies_its_activities_pending_and_with_their_origin(): void
    {
        $day = self::day();

        $day->applyTemplate(self::office());

        self::assertSame(['Trabajar [oficina]', 'Comer [oficina]'], self::activities($day));
        self::assertSame(['oficina'], self::templates($day));
        $origin = $day->activities()[0]->origin();
        self::assertSame([self::OFFICE, self::WORK], [$origin?->templateId()->value(), $origin?->templateActivityId()->value()]);
        self::assertNotSame(self::WORK, $day->activities()[0]->id()->value(), 'La copia tiene su propio id');
    }

    #[Test]
    public function a_day_takes_several_templates_and_loose_activities_in_the_order_of_the_day(): void
    {
        $day = self::day();
        $day->addActivity(self::details('Cenar', '21:00', '22:00'));
        $day->applyTemplate(self::gym());
        $day->applyTemplate(self::office());

        $day->addActivity(self::details('Comprar pan'));

        self::assertSame(['Comprar pan [-]', 'Trabajar [oficina]', 'Comer [oficina]', 'Nadar [gimnasio]', 'Cenar [-]'], self::activities($day));
        self::assertSame(['oficina', 'gimnasio'], self::templates($day));
    }

    /** "Volver a aplicar": vuelve lo retocado y lo borrado, se conserva lo hecho sin duplicarlo y se quita la marca. */
    #[Test]
    public function applying_it_again_restores_what_was_changed_and_keeps_what_is_done(): void
    {
        $day = self::day();
        $day->applyTemplate(self::template(self::OFFICE, [self::WORK => ['Trabajar', '09:00', '14:00'], self::LUNCH => ['Comer', '14:00', '15:00'], self::CALL => ['Llamar', '16:00', '17:00']]));
        $day->applyTemplate(self::gym());
        $day->addActivity(self::details('Comprar pan'));
        $day->markActivity(self::idOf($day, 'Trabajar'), true);
        $day->editActivity(self::idOf($day, 'Comer'), self::details('Comer fuera', '14:00', '16:00'));
        $day->deleteActivity(self::idOf($day, 'Llamar'));
        self::assertSame(['oficina*', 'gimnasio'], self::templates($day));

        $day->applyTemplate(self::template(self::OFFICE, [self::WORK => ['Trabajar menos', '09:00', '12:00'], self::LUNCH => ['Comer', '14:00', '15:00'], self::CALL => ['Llamar', '16:00', '17:00']]));

        self::assertSame(['Comprar pan [-]', 'Trabajar [oficina] ✓', 'Comer [oficina]', 'Llamar [oficina]', 'Nadar [gimnasio]'], self::activities($day));
        self::assertSame(['oficina', 'gimnasio'], self::templates($day));
    }

    #[Test]
    public function a_template_that_would_take_the_day_over_100_activities_is_rejected_and_nothing_changes(): void
    {
        $day = self::dayWithLoose(98);
        $day->applyTemplate(self::office());
        self::assertCount(100, $day->activities());
        $before = self::activities($day);

        try {
            $day->applyTemplate(self::gym());
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException) {
            self::assertSame($before, self::activities($day));
            self::assertSame(['oficina'], self::templates($day));
        }
        $day->applyTemplate(self::office());
        self::assertCount(100, $day->activities(), 'Volver a aplicarla sustituye: no cuenta dos veces');
    }

    // ---- Quitar ----

    #[Test]
    public function removing_a_template_keeps_the_loose_ones_those_of_the_other_and_the_done_ones_as_loose(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->applyTemplate(self::gym());
        $day->addActivity(self::details('Comprar pan'));
        $day->markActivity(self::idOf($day, 'Comer'), true);

        $day->removeTemplate(DayTemplateId::fromString(self::OFFICE));

        self::assertSame(['Comprar pan [-]', 'Comer [-] ✓', 'Nadar [gimnasio]'], self::activities($day));
        self::assertSame(['gimnasio'], self::templates($day));
    }

    #[Test]
    public function removing_a_customized_template_removes_it_too(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->editActivity(self::idOf($day, 'Comer'), self::details('Comer fuera'));

        $day->removeTemplate(DayTemplateId::fromString(self::OFFICE));

        self::assertSame([[], []], [self::activities($day), self::templates($day)]);
    }

    #[Test]
    public function removing_a_template_that_is_not_applied_does_nothing(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());

        $day->removeTemplate(DayTemplateId::fromString(self::GYM));

        self::assertSame(['Trabajar [oficina]', 'Comer [oficina]'], self::activities($day));
        self::assertSame(['oficina'], self::templates($day));
    }

    // ---- Retocar ----

    #[Test]
    public function editing_an_activity_separates_only_its_template_and_keeps_its_id_and_its_mark(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->applyTemplate(self::gym());
        $id = self::idOf($day, 'Trabajar');
        $day->markActivity($id, true);

        $day->editActivity($id, self::details('Trabajar tarde', '16:00', '20:00'));

        self::assertSame(['Comer [oficina]', 'Trabajar tarde [oficina] ✓', 'Nadar [gimnasio]'], self::activities($day));
        self::assertTrue($id->equals(self::idOf($day, 'Trabajar tarde')));
        self::assertSame(['oficina*', 'gimnasio'], self::templates($day));
    }

    #[Test]
    public function deleting_an_activity_separates_only_its_template(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->applyTemplate(self::gym());

        $day->deleteActivity(self::idOf($day, 'Comer'));

        self::assertSame(['Trabajar [oficina]', 'Nadar [gimnasio]'], self::activities($day));
        self::assertSame(['oficina*', 'gimnasio'], self::templates($day));
    }

    #[Test]
    public function marking_and_unmarking_do_not_separate_the_template(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $id = self::idOf($day, 'Comer');

        $day->markActivity($id, true);
        $day->markActivity($id, true);
        self::assertSame(['Trabajar [oficina]', 'Comer [oficina] ✓'], self::activities($day));
        $day->markActivity($id, false);

        self::assertSame(['Trabajar [oficina]', 'Comer [oficina]'], self::activities($day));
        self::assertSame(['oficina'], self::templates($day));
    }

    #[Test]
    public function changing_a_loose_activity_separates_nothing(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->addActivity(self::details('Comprar pan'));
        $day->addActivity(self::details('Leer'));

        $day->editActivity(self::idOf($day, 'Comprar pan'), self::details('Comprar fruta'));
        $day->deleteActivity(self::idOf($day, 'Leer'));

        self::assertSame(['Comprar fruta [-]', 'Trabajar [oficina]', 'Comer [oficina]'], self::activities($day));
        self::assertSame(['oficina'], self::templates($day));
    }

    #[Test]
    public function a_day_with_100_activities_takes_no_more(): void
    {
        $day = self::dayWithLoose(99);
        $day->addActivity(self::details('La 100'));

        try {
            $day->addActivity(self::details('La 101'));
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException) {
            self::assertCount(100, $day->activities());
        }
    }

    /** @param Closure(PlannedDay, PlannedActivityId): void $change */
    #[Test]
    #[DataProvider('changesOfAnActivity')]
    public function an_activity_that_is_not_in_the_day_is_not_found_and_nothing_changes(Closure $change): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());

        try {
            $change($day, PlannedActivityId::generate());
            self::fail('Se esperaba PlannedActivityNotFoundException');
        } catch (PlannedActivityNotFoundException) {
            self::assertSame(['Trabajar [oficina]', 'Comer [oficina]'], self::activities($day));
            self::assertSame(['oficina'], self::templates($day));
        }
    }

    /** @return array<string, array{Closure(PlannedDay, PlannedActivityId): void}> */
    public static function changesOfAnActivity(): array
    {
        return [
            'editar'    => [static fn(PlannedDay $day, PlannedActivityId $id) => $day->editActivity($id, self::details('Otra'))],
            'borrar'    => [static fn(PlannedDay $day, PlannedActivityId $id) => $day->deleteActivity($id)],
            'marcar'    => [static fn(PlannedDay $day, PlannedActivityId $id) => $day->markActivity($id, true)],
        ];
    }

    // ---- La plantilla cambia ----

    #[Test]
    public function a_change_in_the_template_replaces_the_pending_ones_and_respects_the_done_ones(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->applyTemplate(self::gym());
        $day->addActivity(self::details('Comprar pan'));
        $day->markActivity(self::idOf($day, 'Comer'), true);
        $work = self::idOf($day, 'Trabajar');

        $day->syncWithTemplate(self::template(self::OFFICE, [
            self::WORK => ['Trabajar menos', '10:00', '12:00'], self::LUNCH => ['Comer pronto', '13:00', '14:00'], self::CALL => ['Llamar', '16:00', '17:00'],
        ]));

        self::assertSame(['Comprar pan [-]', 'Trabajar menos [oficina]', 'Comer [oficina] ✓', 'Llamar [oficina]', 'Nadar [gimnasio]'], self::activities($day));
        self::assertSame(['oficina', 'gimnasio'], self::templates($day));
        self::assertTrue($work->equals(self::idOf($day, 'Trabajar menos')), 'Una página abierta antes del cambio todavía puede marcarla');
    }

    #[Test]
    public function an_activity_that_leaves_the_template_leaves_the_day_unless_it_is_done(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->markActivity(self::idOf($day, 'Comer'), true);

        $day->syncWithTemplate(self::template(self::OFFICE, [self::CALL => ['Llamar', '16:00', '17:00']]));

        self::assertSame(['Comer [oficina] ✓', 'Llamar [oficina]'], self::activities($day));
    }

    #[Test]
    public function a_change_does_not_reach_a_day_where_the_template_was_customized_or_is_not_applied(): void
    {
        $customized = self::day();
        $customized->applyTemplate(self::office());
        $customized->deleteActivity(self::idOf($customized, 'Comer'));
        $without = self::day();
        $without->applyTemplate(self::gym());

        foreach ([$customized, $without] as $day) {
            $day->syncWithTemplate(self::template(self::OFFICE, [self::CALL => ['Llamar', '16:00', '17:00']]));
        }

        self::assertSame(['Trabajar [oficina]'], self::activities($customized));
        self::assertSame(['oficina*'], self::templates($customized));
        self::assertSame(['Nadar [gimnasio]'], self::activities($without));
        self::assertSame(['gimnasio'], self::templates($without));
    }

    #[Test]
    public function customizing_one_template_does_not_stop_the_changes_of_the_other(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->applyTemplate(self::gym());
        $day->deleteActivity(self::idOf($day, 'Comer'));

        $day->syncWithTemplate(self::template(self::GYM, [self::SWIM => ['Correr', '18:00', '19:00']]));

        self::assertSame(['Trabajar [oficina]', 'Correr [gimnasio]'], self::activities($day));
    }

    /** Un cambio que propaga una plantilla no puede fallar por lo lleno que esté un día. */
    #[Test]
    public function a_change_in_the_template_can_take_the_day_over_100_activities(): void
    {
        $day = self::dayWithLoose(98);
        $day->applyTemplate(self::office());

        $day->syncWithTemplate(self::template(self::OFFICE, [
            self::WORK => ['Trabajar', '09:00', '14:00'], self::LUNCH => ['Comer', '14:00', '15:00'], self::CALL => ['Llamar', '16:00', '17:00'],
        ]));

        self::assertCount(101, $day->activities());
        $reloaded = PlannedDay::reconstitute($day->ownerId(), $day->date(), $day->templates(), $day->activities());
        self::assertCount(101, $reloaded->activities(), 'Y ese día se puede volver a leer');
    }

    // ---- La plantilla se borra ----

    #[Test]
    public function deleting_the_template_clears_its_pending_ones_and_the_done_ones_stay_as_loose(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->applyTemplate(self::gym());
        $day->markActivity(self::idOf($day, 'Trabajar'), true);

        $day->clearDeletedTemplate(DayTemplateId::fromString(self::OFFICE));

        self::assertSame(['Trabajar [-] ✓', 'Nadar [gimnasio]'], self::activities($day));
        self::assertSame(['gimnasio'], self::templates($day));
    }

    #[Test]
    public function a_customized_day_keeps_everything_when_the_template_is_deleted(): void
    {
        $day = self::day();
        $day->applyTemplate(self::office());
        $day->editActivity(self::idOf($day, 'Comer'), self::details('Comer fuera', '15:00', '16:00'));

        $day->clearDeletedTemplate(DayTemplateId::fromString(self::OFFICE));

        self::assertSame(['Trabajar [oficina]', 'Comer fuera [oficina]'], self::activities($day));
        self::assertSame(['oficina*'], self::templates($day));
    }

    // ---- Lo guardado ----

    #[Test]
    public function a_stored_day_comes_back_as_it_was_in_the_order_of_the_day(): void
    {
        $day = PlannedDay::reconstitute(OwnerId::fromString(self::ANA), PlanDate::create('2026-12-16'), [self::applied(self::GYM), self::applied(self::OFFICE, true)], [
            self::stored(3, 'Nadar', self::GYM, self::SWIM, done: true),
            self::stored(2, 'igual'),
            self::stored(1, 'igual'),
        ]);

        self::assertSame(['igual [-]', 'igual [-]', 'Nadar [gimnasio] ✓'], self::activities($day));
        self::assertSame([self::plannedId(1), self::plannedId(2), self::plannedId(3)], array_map(static fn(PlannedActivity $a) => $a->id()->value(), $day->activities()));
        self::assertSame(['oficina*', 'gimnasio'], self::templates($day));
    }

    /**
     * @param list<AppliedTemplate> $templates
     * @param list<PlannedActivity> $activities
     */
    #[Test]
    #[DataProvider('corruptedDays')]
    public function a_stored_day_that_breaks_the_rules_is_corrupted_data(array $templates, array $activities): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        PlannedDay::reconstitute(OwnerId::fromString(self::ANA), PlanDate::create('2026-12-16'), $templates, $activities);
    }

    /** @return array<string, array{list<AppliedTemplate>, list<PlannedActivity>}> */
    public static function corruptedDays(): array
    {
        return [
            'plantilla repetida'                     => [[self::applied(self::OFFICE), self::applied(self::OFFICE, true)], []],
            'actividad repetida'                     => [[], [self::stored(1, 'Una'), self::stored(1, 'Otra')]],
            'actividad de una plantilla sin aplicar' => [[self::applied(self::GYM)], [self::stored(1, 'Trabajar', self::OFFICE, self::WORK)]],
            'dos copias de la misma'                 => [[self::applied(self::OFFICE)], [self::stored(1, 'Trabajar', self::OFFICE, self::WORK), self::stored(2, 'Trabajar', self::OFFICE, self::WORK, done: true)]],
        ];
    }

    // ---- Ayudantes ----

    private static function day(): PlannedDay
    {
        return PlannedDay::create(OwnerId::fromString(self::ANA), PlanDate::create('2026-12-16'));
    }

    private static function dayWithLoose(int $count): PlannedDay
    {
        $day = self::day();
        for ($i = 1; $i <= $count; $i++) $day->addActivity(self::details("Suelta $i"));

        return $day;
    }

    private static function office(): DayTemplate
    {
        return self::template(self::OFFICE, [self::WORK => ['Trabajar', '09:00', '14:00'], self::LUNCH => ['Comer', '14:00', '15:00']]);
    }

    private static function gym(): DayTemplate
    {
        return self::template(self::GYM, [self::SWIM => ['Nadar', '20:00', '21:00']]);
    }

    /** @param array<string, array{string, string, string}> $activities id => título, inicio y fin */
    private static function template(string $id, array $activities): DayTemplate
    {
        return DayTemplate::reconstitute(
            DayTemplateId::fromString($id),
            OwnerId::fromString(self::ANA),
            DayTemplateName::create(self::NAMES[$id]),
            TemplateActivities::fromStored(array_map(
                static fn(string $activityId, array $a) => new TemplateActivity(TemplateActivityId::fromString($activityId), self::details(...$a)),
                array_keys($activities),
                array_values($activities),
            )),
        );
    }

    private static function details(string $title, ?string $start = null, ?string $end = null): ActivityDetails
    {
        return new ActivityDetails(ActivityTitle::create($title), null, TimeSlot::fromOptional($start, $end), ActivityColor::Blue);
    }

    private static function applied(string $templateId, bool $customized = false): AppliedTemplate
    {
        return new AppliedTemplate(DayTemplateId::fromString($templateId), $customized);
    }

    private static function stored(int $n, string $title, ?string $templateId = null, string $activityId = self::WORK, bool $done = false): PlannedActivity
    {
        return new PlannedActivity(
            PlannedActivityId::fromString(self::plannedId($n)),
            self::details($title),
            $done,
            $templateId === null ? null : new ActivityOrigin(DayTemplateId::fromString($templateId), TemplateActivityId::fromString($activityId)),
        );
    }

    private static function plannedId(int $n): string
    {
        return '019aff3e-7c3d-7e4f-8a51-0000000001' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    }

    private static function idOf(PlannedDay $day, string $title): PlannedActivityId
    {
        foreach ($day->activities() as $activity) {
            if ($activity->details()->title()->value() === $title) return $activity->id();
        }
        self::fail("No hay ninguna actividad \"$title\" en el día");
    }

    /** @return list<string> */
    private static function activities(PlannedDay $day): array
    {
        return array_map(static function (PlannedActivity $a): string {
            $template = $a->origin()?->templateId()->value();

            return $a->details()->title()->value() . ' [' . ($template === null ? '-' : self::NAMES[$template]) . ']' . ($a->isDone() ? ' ✓' : '');
        }, $day->activities());
    }

    /** @return list<string> */
    private static function templates(PlannedDay $day): array
    {
        return array_map(static fn(AppliedTemplate $t) => self::NAMES[$t->templateId()->value()] . ($t->isCustomized() ? '*' : ''), $day->templates());
    }
}
