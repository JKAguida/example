<?php

declare(strict_types=1);

namespace Tests\Contracts\Planning\Domain\Repository;

use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityOrigin;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\AppliedTemplate;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de PlannedDayRepositoryInterface: los mismos casos contra el adaptador de MySQL (PlannedDayRepositoryTest) y
 * contra el fake (InMemoryPlannedDayRepositoryTest).
 *
 * Lo que se fija: un día es de un dueño y una fecha; vuelve entero; guardarlo sustituye lo que había; y un día sin nada
 * se puede pedir para cambiarlo, pero no sale en los listados. El bloqueo lo prueba solo el adaptador.
 */
abstract class PlannedDayRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const OFFICE = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    protected const GYM = '019aff3e-7c3d-7e4f-8a51-0000000000a2';
    protected const WORK = '019aff3e-7c3d-7e4f-8a51-000000000001';
    protected const SWIM = '019aff3e-7c3d-7e4f-8a51-000000000002';
    protected const DAY = '2026-12-16';

    protected PlannedDayRepositoryInterface $days;

    protected function setUp(): void
    {
        $this->days = $this->createRepository();
        $this->registerOwner(self::ANA);
        $this->registerOwner(self::BETO);
    }

    /** Un repositorio sin ningún día guardado. */
    abstract protected function createRepository(): PlannedDayRepositoryInterface;

    /** Que el dueño exista donde haga falta (en MySQL, la clave foránea pide una fila en users). */
    abstract protected function registerOwner(string $ownerId): void;

    #[Test]
    public function a_day_with_nothing_planned_comes_empty_and_is_not_listed(): void
    {
        $day = $this->find(self::ANA);

        self::assertSame([self::ANA, self::DAY], [$day->ownerId()->value(), $day->date()->value()]);
        self::assertSame([[], []], self::describe($day));
        $this->days->save($day);
        self::assertSame([], $this->between(self::ANA, self::DAY, self::DAY));
    }

    #[Test]
    public function a_saved_day_comes_back_whole_both_ways(): void
    {
        $this->days->save(self::day(self::ANA, self::DAY, [self::OFFICE => true, self::GYM => false], [
            new PlannedActivity(self::plannedId(1), new ActivityDetails(
                ActivityTitle::create('Dormir'), ActivityNotes::create("Sin pantallas\nNi café"), TimeSlot::create('23:00', '07:00'), ActivityColor::Blue,
            ), false, null),
            new PlannedActivity(self::plannedId(2), new ActivityDetails(
                ActivityTitle::create('Cenar'), null, TimeSlot::create('21:30', '00:00'), ActivityColor::Orange,
            ), true, self::origin(self::OFFICE, self::WORK)),
            new PlannedActivity(self::plannedId(3), new ActivityDetails(
                ActivityTitle::create('Comprar pan 🥖'), null, null, ActivityColor::Gray,
            ), false, self::origin(self::GYM, self::SWIM)),
        ]));

        $expected = [
            [[self::OFFICE, true], [self::GYM, false]],
            [
                [self::plannedId(3)->value(), 'Comprar pan 🥖', null, null, null, 'gray', false, self::GYM, self::SWIM],
                [self::plannedId(2)->value(), 'Cenar', null, '21:30', '00:00', 'orange', true, self::OFFICE, self::WORK],
                [self::plannedId(1)->value(), 'Dormir', "Sin pantallas\nNi café", '23:00', '07:00', 'blue', false, null, null],
            ],
        ];
        self::assertSame($expected, self::describe($this->find(self::ANA)));
        self::assertSame($expected, self::describe($this->between(self::ANA, self::DAY, self::DAY)[0]));
    }

    #[Test]
    public function the_same_date_of_another_owner_is_another_day(): void
    {
        $this->days->save(self::day(self::ANA, self::DAY, [], [self::loose(1, 'De Ana')]));
        $this->days->save(self::day(self::BETO, self::DAY, [], [self::loose(2, 'De Beto')]));

        self::assertSame(['De Ana'], self::titles($this->find(self::ANA)));
        self::assertSame(['De Beto'], self::titles($this->find(self::BETO)));
        self::assertCount(1, $this->between(self::ANA, self::DAY, self::DAY));
    }

    #[Test]
    public function the_list_has_the_days_of_the_owner_between_both_dates_included_by_date(): void
    {
        foreach (['2026-12-20' => 1, '2026-12-19' => 2, '2026-12-13' => 3, '2026-12-12' => 4] as $date => $n) {
            $this->days->save(self::day(self::ANA, $date, [], [self::loose($n, $date)]));
        }
        // Un día al que solo le queda la plantilla (se borraron a mano todas sus actividades) también tiene algo.
        $this->days->save(self::day(self::ANA, '2026-12-15', [self::OFFICE => true], []));

        $days = $this->between(self::ANA, '2026-12-13', '2026-12-19');

        self::assertSame(['2026-12-13', '2026-12-15', '2026-12-19'], array_map(static fn(PlannedDay $d) => $d->date()->value(), $days));
        self::assertSame([['2026-12-13'], [], ['2026-12-19']], array_map(self::titles(...), $days));
    }

    /**
     * Desde la fecha, incluida, y por fecha. Salen también los retocados (la regla la aplica el día) y los de una
     * plantilla que ya no existe: los días no tienen clave foránea hacia ella.
     */
    #[Test]
    public function the_dates_using_a_template_from_a_date_on_include_the_customized_ones(): void
    {
        $this->days->save(self::day(self::ANA, '2026-12-20', [self::OFFICE => false], []));
        $this->days->save(self::day(self::ANA, self::DAY, [self::OFFICE => true, self::GYM => false], []));
        $this->days->save(self::day(self::ANA, '2026-12-17', [self::GYM => false], []));
        $this->days->save(self::day(self::ANA, '2026-12-15', [self::OFFICE => false], []));
        $this->days->save(self::day(self::BETO, '2026-12-18', [self::OFFICE => false], []));

        $dates = $this->days->datesUsingTemplateFrom(OwnerId::fromString(self::ANA), DayTemplateId::fromString(self::OFFICE), PlanDate::create(self::DAY));

        self::assertSame([self::DAY, '2026-12-20'], array_map(static fn(PlanDate $d) => $d->value(), $dates));
        self::assertSame([], $this->days->datesUsingTemplateFrom(OwnerId::fromString(self::ANA), DayTemplateId::fromString(self::OFFICE), PlanDate::create('2026-12-21')));
    }

    /** Al volver a guardarlo: algo cambia, algo se va y algo entra, en las plantillas y en las actividades. */
    #[Test]
    public function saving_it_again_replaces_what_it_had(): void
    {
        $this->days->save(self::day(self::ANA, self::DAY, [self::OFFICE => false], [
            new PlannedActivity(self::plannedId(1), new ActivityDetails(
                ActivityTitle::create('Trabajar'), ActivityNotes::create('Correo'), TimeSlot::create('09:00', '14:00'), ActivityColor::Red,
            ), false, self::origin(self::OFFICE, self::WORK)),
            self::loose(2, 'Se va'),
        ]));

        $this->days->save(self::day(self::ANA, self::DAY, [self::GYM => true], [
            new PlannedActivity(self::plannedId(1), new ActivityDetails(ActivityTitle::create('Trabajar menos'), null, null, ActivityColor::Teal), true, null),
            self::loose(3, 'Entra'),
        ]));
        self::assertSame(
            [[[self::GYM, true]], [
                [self::plannedId(3)->value(), 'Entra', null, null, null, 'green', false, null, null],
                [self::plannedId(1)->value(), 'Trabajar menos', null, null, null, 'teal', true, null, null],
            ]],
            self::describe($this->find(self::ANA)),
        );

        $this->days->save(self::day(self::ANA, self::DAY, [self::GYM => false], []));
        self::assertSame([[[self::GYM, false]], []], self::describe($this->find(self::ANA)));
    }

    #[Test]
    public function a_day_that_is_not_saved_does_not_change_what_is_stored(): void
    {
        $this->days->save(self::day(self::ANA, self::DAY, [], [self::loose(1, 'Guardada')]));

        $this->find(self::ANA)->deleteActivity(self::plannedId(1));

        self::assertSame(['Guardada'], self::titles($this->find(self::ANA)));
    }

    protected function find(string $owner, string $date = self::DAY): PlannedDay
    {
        return $this->days->findForUpdate(OwnerId::fromString($owner), PlanDate::create($date));
    }

    /** @return list<PlannedDay> */
    protected function between(string $owner, string $from, string $to): array
    {
        return $this->days->findBetween(OwnerId::fromString($owner), PlanDate::create($from), PlanDate::create($to));
    }

    /**
     * @param array<string, bool> $templates si está retocada, por el id de la plantilla
     * @param list<PlannedActivity> $activities
     */
    protected static function day(string $owner, string $date, array $templates, array $activities): PlannedDay
    {
        return PlannedDay::reconstitute(OwnerId::fromString($owner), PlanDate::create($date), array_map(
            static fn(string $id, bool $customized) => new AppliedTemplate(DayTemplateId::fromString($id), $customized),
            array_keys($templates),
            array_values($templates),
        ), $activities);
    }

    protected static function loose(int $n, string $title): PlannedActivity
    {
        return new PlannedActivity(self::plannedId($n), new ActivityDetails(ActivityTitle::create($title), null, null, ActivityColor::Green), false, null);
    }

    protected static function origin(string $templateId, string $activityId): ActivityOrigin
    {
        return new ActivityOrigin(DayTemplateId::fromString($templateId), TemplateActivityId::fromString($activityId));
    }

    protected static function plannedId(int $n): PlannedActivityId
    {
        return PlannedActivityId::fromString("019aff3e-7c3d-7e4f-8a51-00000000010$n");
    }

    /** @return list<string> */
    protected static function titles(PlannedDay $day): array
    {
        return array_map(static fn(PlannedActivity $a) => $a->details()->title()->value(), $day->activities());
    }

    /**
     * Las plantillas (id y si está retocada) y las actividades: id, título, notas, inicio, fin, color, hecha, plantilla y
     * actividad de la plantilla.
     *
     * @return array{list<array{string, bool}>, list<array{string, string, ?string, ?string, ?string, string, bool, ?string, ?string}>}
     */
    protected static function describe(PlannedDay $day): array
    {
        return [
            array_map(static fn(AppliedTemplate $t) => [$t->templateId()->value(), $t->isCustomized()], $day->templates()),
            array_map(static fn(PlannedActivity $a) => [
                $a->id()->value(),
                $a->details()->title()->value(),
                $a->details()->notes()?->value(),
                $a->details()->timeSlot()?->start(),
                $a->details()->timeSlot()?->end(),
                $a->details()->color()->value,
                $a->isDone(),
                $a->origin()?->templateId()->value(),
                $a->origin()?->templateActivityId()->value(),
            ], $day->activities()),
        ];
    }
}
