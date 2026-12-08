<?php

declare(strict_types=1);

namespace Tests\Contracts\Training\Domain\Repository;

use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de WorkoutRepositoryInterface: los mismos casos contra el adaptador de MySQL (WorkoutRepositoryTest)
 * y contra el fake (InMemoryWorkoutRepositoryTest).
 *
 * Lo que se fija: una sesión vuelve entera (también sin rutina); el listado es solo del dueño, de la más reciente
 * a la más antigua por inicio (a igual inicio, el id mayor primero) y respeta el límite; y una sesión guardada no
 * se reescribe (guardar dos veces el mismo id falla).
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

    protected WorkoutRepositoryInterface $workouts;

    protected function setUp(): void
    {
        $this->workouts = $this->createRepository();
        $this->registerOwner(self::ANA);
        $this->registerOwner(self::BETO);
        $this->registerRoutine(self::TORSO, self::ANA, 'Torso');
        $this->registerRoutine(self::DE_BETO, self::BETO, 'Pierna');
    }

    /** Un repositorio sin ninguna sesión guardada. */
    abstract protected function createRepository(): WorkoutRepositoryInterface;

    /** Que el dueño exista donde haga falta (en MySQL, la clave foránea pide una fila en users). */
    abstract protected function registerOwner(string $ownerId): void;

    /** Que la rutina exista donde haga falta (en MySQL, la clave foránea de la sesión). */
    abstract protected function registerRoutine(string $routineId, string $ownerId, string $name): void;

    protected static function workout(string $id, string $owner, ?string $routine, string $name, string $start, string $end): Workout
    {
        return Workout::reconstitute(
            WorkoutId::fromString($id),
            OwnerId::fromString($owner),
            $routine === null ? null : RoutineId::fromString($routine),
            RoutineName::create($name),
            WorkoutPeriod::fromStored($start, $end),
        );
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

    #[Test]
    public function a_saved_workout_cannot_be_saved_again(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));

        $thrown = $this->catchFrom(fn() => $this->workouts->save(
            self::workout(self::W1, self::ANA, self::TORSO, 'Otro nombre', '2026-12-07 18:00:00', '2026-12-07 19:00:00')
        ));

        self::assertNotNull($thrown);
        self::assertSame([self::W1 . ' 2026-12-07 16:30:00'], $this->listed(self::ANA));
    }
}
