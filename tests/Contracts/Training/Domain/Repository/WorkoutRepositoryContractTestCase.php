<?php

declare(strict_types=1);

namespace Tests\Contracts\Training\Domain\Repository;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de WorkoutRepositoryInterface: los mismos casos contra el adaptador de MySQL (WorkoutRepositoryTest)
 * y contra el fake (InMemoryWorkoutRepositoryTest).
 *
 * Lo que se fija: una sesión vuelve entera (también sin rutina, y con sus entradas y series hechas en orden); el
 * listado es solo del dueño, de la más reciente a la más antigua por inicio (a igual inicio, el id mayor primero),
 * cada sesión con sus propias entradas, y respeta el límite; todas las del dueño (allByOwner) salen igual, sin
 * límite; una sesión se busca por id solo entre las del dueño; y una sesión guardada no se reescribe (guardar dos veces
 * el mismo id, de cualquier dueño, es un error del cliente, porque el id lo genera el navegador).
 */
abstract class WorkoutRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const TORSO = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    protected const DE_BETO = '019aff3e-7c3d-7e4f-8a51-0000000000a2';
    protected const W1 = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    protected const W2 = '019aff3e-7c3d-7e4f-8a51-0000000000c2';
    protected const W3 = '019aff3e-7c3d-7e4f-8a51-0000000000c3';
    protected const W4 = '019aff3e-7c3d-7e4f-8a51-0000000000c4';
    protected const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';
    protected const CURL = '019aff3e-7c3d-7e4f-8a51-000000000003';

    protected WorkoutRepositoryInterface $workouts;

    protected function setUp(): void
    {
        $this->workouts = $this->createRepository();
        $this->registerOwner(self::ANA);
        $this->registerOwner(self::BETO);
        $this->registerRoutine(self::TORSO, self::ANA, 'Torso');
        $this->registerRoutine(self::DE_BETO, self::BETO, 'Pierna');
        $this->registerExercise(self::PRESS, self::ANA, 'Press');
        $this->registerExercise(self::CURL, self::ANA, 'Curl');
    }

    /** Un repositorio sin ninguna sesión guardada. */
    abstract protected function createRepository(): WorkoutRepositoryInterface;

    /** Que el dueño exista donde haga falta (en MySQL, la clave foránea pide una fila en users). */
    abstract protected function registerOwner(string $ownerId): void;

    /** Que la rutina exista donde haga falta (en MySQL, la clave foránea de la sesión). */
    abstract protected function registerRoutine(string $routineId, string $ownerId, string $name): void;

    /** Que el ejercicio exista donde haga falta (en MySQL, la clave foránea de las entradas de la sesión). */
    abstract protected function registerExercise(string $exerciseId, string $ownerId, string $name): void;

    /** @param list<WorkoutEntry> $entries */
    protected static function workout(string $id, string $owner, ?string $routine, string $name, string $start, string $end, array $entries = []): Workout
    {
        return Workout::reconstitute(
            WorkoutId::fromString($id),
            OwnerId::fromString($owner),
            $routine === null ? null : RoutineId::fromString($routine),
            RoutineName::create($name),
            WorkoutPeriod::fromStored($start, $end),
            $entries,
        );
    }

    /** @param list<array{0:int, 1:Side, 2:?int, 3?:int|float|null}> $done serie, lado, repeticiones y, si se da, peso en kg */
    protected static function entry(?string $exercise, string $name, bool $unilateral, int $sets, int $min, int $max, ?float $kg, array $done = []): WorkoutEntry
    {
        return WorkoutEntry::create(
            $exercise === null ? null : ExerciseId::fromString($exercise), ExerciseName::create($name), $unilateral,
            Sets::create($sets), RepRange::create($min, $max), $kg === null ? null : Weight::fromKg($kg),
            array_map(static fn(array $s) => new CompletedSet(
                $s[0], $s[1], $s[2] === null ? null : RepCount::create($s[2]), ($s[3] ?? null) === null ? null : Weight::fromKg($s[3]),
            ), $done),
        );
    }

    /** @return list<string> cada entrada como "ejercicio nombre uni series min-max kg | serie lado reps kg, …" (kg en centésimas) */
    protected static function describe(Workout $workout): array
    {
        return array_map(static fn(WorkoutEntry $e) => sprintf(
            '%s %s %s %d %d-%d %s | %s',
            $e->exerciseId()?->value() ?? 'null', $e->exerciseName()->value(), $e->isUnilateral() ? 'uni' : 'bi',
            $e->sets()->value(), $e->reps()->min(), $e->reps()->max(), $e->weight()?->hundredths() ?? 'null',
            implode(', ', array_map(static fn(CompletedSet $s) => $s->setIndex() . ' ' . $s->side()->value . ' ' . ($s->reps()?->value() ?? '-') . ' ' . ($s->weight()?->hundredths() ?? '-'), $e->completedSets())),
        ), $workout->entries());
    }

    /** @return list<string> "id inicio" de cada sesión del listado, en orden */
    protected function listed(string $owner, int $limit = 10): array
    {
        return array_map(
            static fn(Workout $w) => $w->id()->value() . ' ' . $w->period()->startedAt()->format('Y-m-d H:i:s'),
            $this->workouts->latestByOwner(OwnerId::fromString($owner), max(1, $limit)),
        );
    }

    #[Test]
    public function without_workouts_the_list_is_empty(): void
    {
        self::assertSame([], $this->listed(self::ANA));
    }

    #[Test]
    public function a_saved_workout_comes_back_whole(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:22:10'));

        $found = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);

        self::assertCount(1, $found);
        self::assertSame(self::W1, $found[0]->id()->value());
        self::assertSame(self::ANA, $found[0]->ownerId()->value());
        self::assertSame(self::TORSO, $found[0]->routineId()?->value());
        self::assertSame('Torso', $found[0]->routineName()->value());
        self::assertSame('2026-12-07 16:30:00', $found[0]->period()->startedAt()->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-07 17:22:10', $found[0]->period()->endedAt()->format('Y-m-d H:i:s'));
        self::assertSame('UTC', $found[0]->period()->startedAt()->getTimezone()->getName());
        self::assertSame([], $found[0]->entries());
    }

    #[Test]
    public function a_saved_workout_comes_back_with_its_entries_and_sets_in_order(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:22:10', [
            self::entry(self::CURL, 'Curl', true, 3, 8, 12, 12.5, [[2, Side::Left, null, 15], [0, Side::Right, 9, 12.5], [0, Side::Left, 10]]),
            self::entry(self::PRESS, 'Press', false, 4, 6, 6, null, []),
            self::entry(null, 'Remo que ya no está', false, 2, 10, 15, 40, [[1, Side::Both, 100, 1000], [0, Side::Both, 1, 0.01]]),
        ]));

        $found = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);

        // El peso de cada serie vuelve con su serie, también en los límites (0,01 y 1000 kg).
        self::assertSame([
            self::CURL . ' Curl uni 3 8-12 1250 | 0 left 10 -, 0 right 9 1250, 2 left - 1500',
            self::PRESS . ' Press bi 4 6-6 null | ',
            'null Remo que ya no está bi 2 10-15 4000 | 0 both 1 1, 1 both 100 100000',
        ], self::describe($found[0]));
    }

    #[Test]
    public function each_listed_workout_comes_with_its_own_entries(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-01 10:00:00', '2026-12-01 11:00:00', [
            self::entry(self::PRESS, 'Press', false, 3, 8, 12, null, [[0, Side::Both, 8]]),
        ]));
        $this->workouts->save(self::workout(self::W2, self::ANA, self::TORSO, 'Torso', '2026-12-02 10:00:00', '2026-12-02 11:00:00', [
            self::entry(self::CURL, 'Curl', true, 2, 10, 10, null, [[1, Side::Right, 7]]),
            self::entry(self::PRESS, 'Press', false, 3, 8, 12, null, [[2, Side::Both, 9]]),
        ]));
        $this->workouts->save(self::workout(self::W3, self::ANA, self::TORSO, 'Torso', '2026-12-03 10:00:00', '2026-12-03 11:00:00'));

        $found = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);

        self::assertSame([[], [
            self::CURL . ' Curl uni 2 10-10 null | 1 right 7 -',
            self::PRESS . ' Press bi 3 8-12 null | 2 both 9 -',
        ], [
            self::PRESS . ' Press bi 3 8-12 null | 0 both 8 -',
        ]], array_map(self::describe(...), $found));
    }

    #[Test]
    public function a_workout_without_routine_comes_back_without_routine(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, null, 'Una que ya no está', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));

        $found = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);

        self::assertNull($found[0]->routineId());
        self::assertSame('Una que ya no está', $found[0]->routineName()->value());
    }

    #[Test]
    public function the_list_is_only_the_owners_newest_first_and_by_id_when_they_start_together(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-01 10:00:00', '2026-12-01 11:00:00'));
        $this->workouts->save(self::workout(self::W3, self::ANA, self::TORSO, 'Torso', '2026-12-03 10:00:00', '2026-12-03 11:00:00'));
        $this->workouts->save(self::workout(self::W2, self::ANA, self::TORSO, 'Torso', '2026-12-03 10:00:00', '2026-12-03 10:30:00'));
        $this->workouts->save(self::workout(self::W4, self::BETO, self::DE_BETO, 'Pierna', '2026-12-04 10:00:00', '2026-12-04 11:00:00'));

        self::assertSame([
            self::W3 . ' 2026-12-03 10:00:00',
            self::W2 . ' 2026-12-03 10:00:00',
            self::W1 . ' 2026-12-01 10:00:00',
        ], $this->listed(self::ANA));
        self::assertSame([self::W4 . ' 2026-12-04 10:00:00'], $this->listed(self::BETO));
    }

    #[Test]
    public function the_list_keeps_the_newest_up_to_the_limit(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-01 10:00:00', '2026-12-01 11:00:00'));
        $this->workouts->save(self::workout(self::W2, self::ANA, self::TORSO, 'Torso', '2026-12-02 10:00:00', '2026-12-02 11:00:00'));
        $this->workouts->save(self::workout(self::W3, self::ANA, self::TORSO, 'Torso', '2026-12-03 10:00:00', '2026-12-03 11:00:00'));

        self::assertSame([self::W3 . ' 2026-12-03 10:00:00', self::W2 . ' 2026-12-02 10:00:00'], $this->listed(self::ANA, 2));
    }

    /** Para las estadísticas: todas, sin límite, en el mismo orden que el listado y cada una con sus entradas. */
    #[Test]
    public function all_of_the_owners_workouts_come_back_newest_first_with_their_entries(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-01 10:00:00', '2026-12-01 11:00:00', [
            self::entry(self::CURL, 'Curl', true, 2, 10, 10, null, [[1, Side::Right, 7, 12.5]]),
        ]));
        $this->workouts->save(self::workout(self::W3, self::ANA, null, 'Vieja', '2026-12-03 10:00:00', '2026-12-03 11:00:00'));
        $this->workouts->save(self::workout(self::W2, self::ANA, self::TORSO, 'Torso', '2026-12-02 10:00:00', '2026-12-02 11:00:00'));
        $this->workouts->save(self::workout(self::W4, self::BETO, self::DE_BETO, 'Pierna', '2026-12-04 10:00:00', '2026-12-04 11:00:00'));

        $all = $this->workouts->allByOwner(OwnerId::fromString(self::ANA));

        self::assertSame([self::W3, self::W2, self::W1], array_map(static fn(Workout $w) => $w->id()->value(), $all));
        self::assertSame([[], [], [self::CURL . ' Curl uni 2 10-10 null | 1 right 7 1250']], array_map(self::describe(...), $all));
        self::assertSame([self::W4], array_map(static fn(Workout $w) => $w->id()->value(), $this->workouts->allByOwner(OwnerId::fromString(self::BETO))));
    }

    /** Más que las 50 del listado de la página de entrenar: las estadísticas cuentan todo el historial. */
    #[Test]
    public function all_of_them_has_no_limit(): void
    {
        $first = new \DateTimeImmutable('2026-10-01 08:00:00');
        for ($day = 0; $day < 51; $day++) {
            $start = $first->modify("+$day days");
            $this->workouts->save(self::workout(
                WorkoutId::generate()->value(), self::ANA, self::TORSO, 'Torso',
                $start->format('Y-m-d H:i:s'), $start->modify('+1 hour')->format('Y-m-d H:i:s'),
            ));
        }

        self::assertCount(51, $this->workouts->allByOwner(OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function without_workouts_all_of_them_is_an_empty_list(): void
    {
        self::assertSame([], $this->workouts->allByOwner(OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function a_saved_workout_cannot_be_saved_again(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));

        $thrown = $this->catchFrom(fn() => $this->workouts->save(
            self::workout(self::W1, self::ANA, self::TORSO, 'Otro nombre', '2026-12-07 18:00:00', '2026-12-07 19:00:00')
        ));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([self::W1 . ' 2026-12-07 16:30:00'], $this->listed(self::ANA));
    }

    /** El id lo genera el navegador: uno que ya es de otro usuario no se guarda, ni se revela de quién es. */
    #[Test]
    public function an_id_already_used_by_another_owner_is_client_input(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));

        $thrown = $this->catchFrom(fn() => $this->workouts->save(
            self::workout(self::W1, self::BETO, self::DE_BETO, 'Pierna', '2026-12-07 18:00:00', '2026-12-07 19:00:00')
        ));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->listed(self::BETO));
        self::assertSame([self::W1 . ' 2026-12-07 16:30:00'], $this->listed(self::ANA));
    }

    #[Test]
    public function a_workout_is_found_by_its_id_whole_with_its_entries(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:22:10', [
            self::entry(self::CURL, 'Curl', true, 3, 8, 12, 12.5, [[0, Side::Right, 9, 14], [0, Side::Left, 10]]),
        ]));
        $this->workouts->save(self::workout(self::W2, self::ANA, self::TORSO, 'Torso', '2026-12-08 16:30:00', '2026-12-08 17:00:00'));

        $found = $this->workouts->findByIdAndOwner(WorkoutId::fromString(self::W1), OwnerId::fromString(self::ANA));

        self::assertNotNull($found);
        self::assertSame(self::W1, $found->id()->value());
        self::assertSame(self::ANA, $found->ownerId()->value());
        self::assertSame(self::TORSO, $found->routineId()?->value());
        self::assertSame('2026-12-07 17:22:10', $found->period()->endedAt()->format('Y-m-d H:i:s'));
        self::assertSame([self::CURL . ' Curl uni 3 8-12 1250 | 0 left 10 -, 0 right 9 1400'], self::describe($found));
    }

    #[Test]
    public function the_workout_of_another_owner_or_one_that_does_not_exist_is_not_found(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));

        self::assertNull($this->workouts->findByIdAndOwner(WorkoutId::fromString(self::W1), OwnerId::fromString(self::BETO)));
        self::assertNull($this->workouts->findByIdAndOwner(WorkoutId::fromString(self::W2), OwnerId::fromString(self::ANA)));
    }
}
