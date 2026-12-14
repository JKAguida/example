<?php

declare(strict_types=1);

namespace Tests\Training\Domain\Entity;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Domain\ValueObject\WorkoutStart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Una sesión que todavía no se ha terminado, guardada para continuarla en otro dispositivo. Nace de la rutina (que le
 * da el dueño) con la versión 1; cada vez que un dispositivo manda sus casillas, las sustituye enteras y sube la
 * versión. Si las casillas cuadran con la rutina no se mira aquí, sino al terminar (Workout::record()), como antes.
 */
#[CoversClass(WorkoutInProgress::class)]
#[UsesClass(MarkedSet::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutStart::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(Routine::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Weight::class)]
#[UsesClass(Side::class)]
#[UsesClass(UUIDv7::class)]
final class WorkoutInProgressTest extends TestCase
{
    use CatchesWhatIsThrown;

    private const WORKOUT = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    private const ROUTINE = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';
    private const CURL = '019aff3e-7c3d-7e4f-8a51-000000000003';

    private static function torso(): Routine
    {
        $entries = RoutineEntries::create([
            new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(4), RepRange::create(8, 12), null),
            new RoutineEntry(ExerciseId::fromString(self::CURL), Sets::create(2), RepRange::create(10, 10), null),
        ]);
        return Routine::reconstitute(RoutineId::fromString(self::ROUTINE), OwnerId::fromString(self::ANA), RoutineName::create('Torso'), $entries);
    }

    private static function mark(int $entry, int $set, Side $side = Side::Both, string $exercise = self::PRESS, ?int $reps = null, int|float|null $kg = null): MarkedSet
    {
        return new MarkedSet($entry, ExerciseId::fromString($exercise), new CompletedSet(
            $set, $side, $reps === null ? null : RepCount::create($reps), $kg === null ? null : Weight::fromKg($kg),
        ));
    }

    /** @param list<MarkedSet> $marks */
    private static function start(array $marks = []): WorkoutInProgress
    {
        return WorkoutInProgress::start(WorkoutId::fromString(self::WORKOUT), self::torso(), WorkoutStart::fromStored('2026-12-14 17:00:00'), $marks);
    }

    /** @return list<string> "entrada serie lado ejercicio reps peso" de cada casilla, en el orden en que salen */
    private static function marks(WorkoutInProgress $workout): array
    {
        return array_map(static fn(MarkedSet $m) => sprintf(
            '%d %d %s %s %s %s', $m->entry(), $m->set()->setIndex(), $m->set()->side()->value,
            $m->exerciseId()->value() === self::PRESS ? 'press' : 'curl',
            $m->set()->reps()?->value() ?? '-', $m->set()->weight()?->hundredths() ?? '-',
        ), $workout->marked());
    }

    #[Test]
    public function it_starts_from_the_routine_with_its_owner_and_the_first_version(): void
    {
        $workout = self::start();

        self::assertSame(self::WORKOUT, $workout->id()->value());
        self::assertSame(self::ANA, $workout->ownerId()->value());
        self::assertSame(self::ROUTINE, $workout->routineId()->value());
        self::assertSame('2026-12-14 17:00:00', $workout->startedAt()->value()->format('Y-m-d H:i:s'));
        self::assertSame(1, $workout->version());
        self::assertSame([], $workout->marked());
    }

    #[Test]
    public function the_marked_sets_come_out_by_entry_then_set_and_left_before_right(): void
    {
        $workout = self::start([
            self::mark(1, 0, Side::Right, self::CURL, 9),
            self::mark(0, 2, Side::Both, self::PRESS, null, 60),
            self::mark(1, 0, Side::Left, self::CURL, 10, 12.5),
            self::mark(0, 0),
        ]);

        self::assertSame([
            '0 0 both press - -',
            '0 2 both press - 6000',
            '1 0 left curl 10 1250',
            '1 0 right curl 9 -',
        ], self::marks($workout));
    }

    /**
     * Que cuadren con la rutina se mira al terminar: si la rutina se edita mientras se entrena, guardar la sesión en
     * curso no falla, y el aviso llega al pulsar "Terminar" (la página ya quita las casillas que sobran al recargar).
     */
    #[Test]
    public function marks_that_do_not_fit_the_routine_are_kept_until_the_workout_is_finished(): void
    {
        $workout = self::start([self::mark(5, 7, Side::Left, self::CURL)]);

        self::assertSame(['5 7 left curl - -'], self::marks($workout));
    }

    #[Test]
    #[DataProvider('invalidMarks')]
    public function a_mark_out_of_the_possible_positions_or_repeated_is_client_input(MarkedSet ...$marks): void
    {
        $thrown = $this->catchFrom(fn() => self::start(array_values($marks)));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
    }

    /** @return array<string, list<MarkedSet>> */
    public static function invalidMarks(): array
    {
        return [
            'entrada negativa'                  => [self::mark(-1, 0)],
            'entrada 30 (la rutina tiene 30 como mucho)' => [self::mark(30, 0)],
            'serie negativa'                    => [self::mark(0, -1)],
            'serie 20 (20 series como mucho)'   => [self::mark(0, 20)],
            'la misma casilla dos veces'        => [self::mark(0, 1, Side::Both, self::PRESS, 8), self::mark(0, 1, Side::Both, self::PRESS, 10)],
            'el mismo lado dos veces'           => [self::mark(1, 0, Side::Left, self::CURL), self::mark(1, 0, Side::Left, self::CURL)],
        ];
    }

    #[Test]
    public function the_last_possible_positions_are_accepted(): void
    {
        $workout = self::start([self::mark(29, 19)]);

        self::assertSame(['29 19 both press - -'], self::marks($workout));
    }

    #[Test]
    public function the_same_set_on_both_sides_is_two_different_marks(): void
    {
        $workout = self::start([self::mark(1, 0, Side::Left, self::CURL), self::mark(1, 0, Side::Right, self::CURL)]);

        self::assertCount(2, $workout->marked());
    }

    #[Test]
    public function replacing_the_marks_keeps_everything_else_and_raises_the_version(): void
    {
        $workout = self::start([self::mark(0, 0)]);

        $workout->replaceMarks([self::mark(0, 1, Side::Both, self::PRESS, 8), self::mark(0, 0, Side::Both, self::PRESS, 10)]);

        self::assertSame(['0 0 both press 10 -', '0 1 both press 8 -'], self::marks($workout));
        self::assertSame(2, $workout->version());
        self::assertSame(self::WORKOUT, $workout->id()->value());
        self::assertSame(self::ROUTINE, $workout->routineId()->value());
        self::assertSame('2026-12-14 17:00:00', $workout->startedAt()->value()->format('Y-m-d H:i:s'));

        $workout->replaceMarks([]);

        self::assertSame([], $workout->marked());
        self::assertSame(3, $workout->version());
    }

    #[Test]
    public function marks_that_break_the_rules_change_nothing(): void
    {
        $workout = self::start([self::mark(0, 0)]);

        $thrown = $this->catchFrom(fn() => $workout->replaceMarks([self::mark(0, 1), self::mark(0, 1)]));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame(['0 0 both press - -'], self::marks($workout));
        self::assertSame(1, $workout->version());
    }

    #[Test]
    public function a_stored_one_comes_back_as_it_was(): void
    {
        $workout = WorkoutInProgress::reconstitute(
            WorkoutId::fromString(self::WORKOUT), OwnerId::fromString(self::ANA), RoutineId::fromString(self::ROUTINE),
            WorkoutStart::fromStored('2026-12-14 17:00:00'), [self::mark(1, 0, Side::Right, self::CURL), self::mark(0, 3)], 7,
        );

        self::assertSame(7, $workout->version());
        self::assertSame(self::ANA, $workout->ownerId()->value());
        self::assertSame(['0 3 both press - -', '1 0 right curl - -'], self::marks($workout));
    }
}
