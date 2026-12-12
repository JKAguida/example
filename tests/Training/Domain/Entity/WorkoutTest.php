<?php

declare(strict_types=1);

namespace Tests\Training\Domain\Entity;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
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
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Una sesión de entrenamiento: cuándo se entrenó una rutina y qué series se hicieron. Copia el nombre de la rutina
 * y sus entradas tal como eran ese día (con el nombre del ejercicio y si era unilateral), para que el historial se
 * siga leyendo si la rutina o sus ejercicios cambian o se borran.
 *
 * Las casillas marcadas las manda el navegador: cada una dice en qué entrada está y de qué ejercicio cree que es.
 * Si no cuadra con la rutina guardada (la rutina cambió mientras se entrenaba), es un error del cliente.
 */
#[CoversClass(Workout::class)]
#[CoversClass(MarkedSet::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(Routine::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Weight::class)]
#[UsesClass(Side::class)]
#[UsesClass(UUIDv7::class)]
final class WorkoutTest extends TestCase
{
    use CatchesWhatIsThrown;

    private const WORKOUT = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    private const ROUTINE = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';
    private const CURL = '019aff3e-7c3d-7e4f-8a51-000000000003';

    private Exercise $press;
    private Exercise $curl;

    protected function setUp(): void
    {
        $owner = OwnerId::fromString(self::ANA);
        $this->press = Exercise::reconstitute(ExerciseId::fromString(self::PRESS), $owner, ExerciseName::create('Press'), null, null, false);
        $this->curl = Exercise::reconstitute(ExerciseId::fromString(self::CURL), $owner, ExerciseName::create('Curl'), null, null, true);
    }

    /** Press 4 × 8-12 con 22,5 kg y curl (unilateral) 2 × 10 a peso corporal. */
    private static function torso(): Routine
    {
        $entries = RoutineEntries::create([
            new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(4), RepRange::create(8, 12), Weight::fromKg(22.5)),
            new RoutineEntry(ExerciseId::fromString(self::CURL), Sets::create(2), RepRange::create(10, 10), null),
        ]);
        return Routine::reconstitute(RoutineId::fromString(self::ROUTINE), OwnerId::fromString(self::ANA), RoutineName::create('Torso'), $entries);
    }

    private static function period(): WorkoutPeriod
    {
        return WorkoutPeriod::fromStored('2026-12-07 16:30:00', '2026-12-07 17:22:10');
    }

    private static function mark(int $entry, string $exercise, int $set, Side $side = Side::Both, ?int $reps = null, int|float|null $kg = null): MarkedSet
    {
        return new MarkedSet($entry, ExerciseId::fromString($exercise), new CompletedSet(
            $set, $side, $reps === null ? null : RepCount::create($reps), $kg === null ? null : Weight::fromKg($kg),
        ));
    }

    /** @param list<MarkedSet> $marks */
    private function record(array $marks = [], ?Routine $routine = null): Workout
    {
        return Workout::record(WorkoutId::fromString(self::WORKOUT), $routine ?? self::torso(), [$this->curl, $this->press], self::period(), $marks);
    }

    /** @return list<string> "serie lado reps peso" de las series marcadas de una entrada (el peso en centésimas) */
    private static function sets(WorkoutEntry $entry): array
    {
        return array_map(
            static fn(CompletedSet $s) => $s->setIndex() . ' ' . $s->side()->value . ' ' . ($s->reps()?->value() ?? '-') . ' ' . ($s->weight()?->hundredths() ?? '-'),
            $entry->completedSets(),
        );
    }

    #[Test]
    public function a_workout_takes_its_owner_routine_and_routine_name_from_the_routine(): void
    {
        $workout = $this->record();

        self::assertSame(self::WORKOUT, $workout->id()->value());
        self::assertSame(self::ANA, $workout->ownerId()->value());
        self::assertSame(self::ROUTINE, $workout->routineId()?->value());
        self::assertSame('Torso', $workout->routineName()->value());
        self::assertSame(52 * 60 + 10, $workout->period()->durationSeconds());
    }

    #[Test]
    public function it_copies_every_entry_of_the_routine_with_its_exercise_as_it_was(): void
    {
        $entries = $this->record()->entries();

        self::assertCount(2, $entries);
        self::assertSame([self::PRESS, 'Press', false, 4, 8, 12, 2250], [
            $entries[0]->exerciseId()?->value(), $entries[0]->exerciseName()->value(), $entries[0]->isUnilateral(),
            $entries[0]->sets()->value(), $entries[0]->reps()->min(), $entries[0]->reps()->max(), $entries[0]->weight()?->hundredths(),
        ]);
        self::assertSame([self::CURL, 'Curl', true, 2, 10, 10, null], [
            $entries[1]->exerciseId()?->value(), $entries[1]->exerciseName()->value(), $entries[1]->isUnilateral(),
            $entries[1]->sets()->value(), $entries[1]->reps()->min(), $entries[1]->reps()->max(), $entries[1]->weight()?->hundredths(),
        ]);
        self::assertSame([[], []], [self::sets($entries[0]), self::sets($entries[1])]);
    }

    #[Test]
    public function each_marked_set_goes_to_its_entry(): void
    {
        $entries = $this->record([
            self::mark(1, self::CURL, 0, Side::Right, 10, 5),
            self::mark(0, self::PRESS, 3, Side::Both, null, 25),
            self::mark(1, self::CURL, 0, Side::Left, 9),
            self::mark(0, self::PRESS, 0, Side::Both, 12, 22.5),
        ])->entries();

        // Con su peso real, aunque no sea el de la rutina (22,5 kg el press, peso corporal el curl).
        self::assertSame(['0 both 12 2250', '3 both - 2500'], self::sets($entries[0]));
        self::assertSame(['0 left 9 -', '0 right 10 500'], self::sets($entries[1]));
    }

    #[Test]
    public function the_same_exercise_twice_in_the_routine_keeps_its_marks_apart(): void
    {
        $twice = Routine::reconstitute(RoutineId::fromString(self::ROUTINE), OwnerId::fromString(self::ANA), RoutineName::create('Press doble'), RoutineEntries::create([
            new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(2), RepRange::create(15, 15), null),
            new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(4), RepRange::create(6, 8), null),
        ]));

        $entries = $this->record([self::mark(1, self::PRESS, 3, Side::Both, 6)], $twice)->entries();

        self::assertSame([[], ['3 both 6 -']], [self::sets($entries[0]), self::sets($entries[1])]);
    }

    #[Test]
    public function a_mark_in_an_entry_the_routine_does_not_have_is_client_input(): void
    {
        $past = $this->catchFrom(fn() => $this->record([self::mark(2, self::PRESS, 0)]));
        // Sin lado de más ni de menos: si -1 se leyera como la entrada 1 (el curl), la casilla valdría.
        $negative = $this->catchFrom(fn() => $this->record([self::mark(-1, self::CURL, 0, Side::Left)]));

        self::assertInstanceOf(InvalidInputException::class, $past);
        self::assertInstanceOf(InvalidInputException::class, $negative);
    }

    /** La rutina cambió mientras se entrenaba: en esa posición ahora hay otro ejercicio. */
    #[Test]
    public function a_mark_whose_exercise_is_not_the_one_in_that_entry_is_client_input(): void
    {
        // La serie y el lado valdrían en la entrada 0 (press, bilateral): solo falla el ejercicio.
        $thrown = $this->catchFrom(fn() => $this->record([self::mark(0, self::CURL, 0)]));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
    }

    #[Test]
    public function a_mark_that_does_not_fit_its_entry_is_client_input(): void
    {
        $noSet = $this->catchFrom(fn() => $this->record([self::mark(1, self::CURL, 2, Side::Left)]));
        $noSide = $this->catchFrom(fn() => $this->record([self::mark(1, self::CURL, 0)]));
        $twice = $this->catchFrom(fn() => $this->record([self::mark(0, self::PRESS, 1), self::mark(0, self::PRESS, 1, Side::Both, 8)]));

        self::assertInstanceOf(InvalidInputException::class, $noSet);
        self::assertInstanceOf(InvalidInputException::class, $noSide);
        self::assertInstanceOf(InvalidInputException::class, $twice);
    }

    /** Quien llama pasa los ejercicios de la rutina; si falta uno es un error suyo, no del cliente. */
    #[Test]
    public function every_exercise_of_the_routine_has_to_be_given(): void
    {
        $thrown = $this->catchFrom(fn() => Workout::record(WorkoutId::generate(), self::torso(), [$this->press], self::period(), []));

        self::assertInstanceOf(\LogicException::class, $thrown);
        self::assertNotInstanceOf(InvalidInputException::class, $thrown);
    }

    #[Test]
    public function the_copies_do_not_change_when_the_routine_or_its_exercises_change(): void
    {
        $routine = self::torso();
        $workout = $this->record([], $routine);

        $routine->update(RoutineName::create('Torso pesado'), RoutineEntries::create([
            new RoutineEntry(ExerciseId::fromString(self::CURL), Sets::create(5), RepRange::create(6, 6), null),
        ]));
        $this->press->update(ExerciseName::create('Press banca'), null, null, true);

        self::assertSame('Torso', $workout->routineName()->value());
        self::assertSame(['Press', false, 4], [
            $workout->entries()[0]->exerciseName()->value(), $workout->entries()[0]->isUnilateral(), $workout->entries()[0]->sets()->value(),
        ]);
        self::assertCount(2, $workout->entries());
    }

    #[Test]
    public function a_stored_workout_may_have_lost_its_routine_and_keeps_its_entries(): void
    {
        $entry = WorkoutEntry::fromStored(null, ExerciseName::fromString('Press'), false, Sets::fromStored(3), RepRange::fromStored(8, 12), null, [
            new CompletedSet(0, Side::Both, RepCount::fromStored(10), Weight::fromStored('60.00')),
        ]);
        $workout = Workout::reconstitute(
            WorkoutId::fromString(self::WORKOUT), OwnerId::fromString(self::ANA), null, RoutineName::fromString('Torso'), self::period(), [$entry]
        );

        self::assertNull($workout->routineId());
        self::assertSame('Torso', $workout->routineName()->value());
        self::assertSame(self::ANA, $workout->ownerId()->value());
        self::assertSame([$entry], $workout->entries());
    }

    /** Las sesiones guardadas antes de la migración 013 no tienen entradas. */
    #[Test]
    public function a_stored_workout_may_have_no_entries(): void
    {
        $workout = Workout::reconstitute(WorkoutId::fromString(self::WORKOUT), OwnerId::fromString(self::ANA), null, RoutineName::fromString('Torso'), self::period(), []);

        self::assertSame([], $workout->entries());
    }
}
