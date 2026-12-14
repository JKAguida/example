<?php

declare(strict_types=1);

namespace Tests\Contracts\Training\Domain\Repository;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
use App\Training\Domain\Repository\WorkoutInProgressRepositoryInterface;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutStart;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de WorkoutInProgressRepositoryInterface: los mismos casos contra el adaptador de MySQL
 * (WorkoutInProgressRepositoryTest) y contra el fake (InMemoryWorkoutInProgressRepositoryTest).
 *
 * Lo que se fija: una sesión en curso vuelve entera, con sus casillas en orden; solo se ve la del dueño; un dueño tiene
 * una como mucho (la segunda es un conflicto); un id que ya usa la de otro dueño es un error del cliente; update()
 * guarda solo si la versión guardada es la esperada y dice si lo consiguió; y update()/delete() no tocan la de otro
 * dueño aunque el id coincida.
 */
abstract class WorkoutInProgressRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const TORSO = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    protected const PIERNA = '019aff3e-7c3d-7e4f-8a51-0000000000a3';
    protected const DE_BETO = '019aff3e-7c3d-7e4f-8a51-0000000000a2';
    protected const W1 = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    protected const W2 = '019aff3e-7c3d-7e4f-8a51-0000000000c2';
    protected const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';
    protected const CURL = '019aff3e-7c3d-7e4f-8a51-000000000003';

    protected WorkoutInProgressRepositoryInterface $inProgress;

    protected function setUp(): void
    {
        $this->inProgress = $this->createRepository();
        $this->registerOwner(self::ANA);
        $this->registerOwner(self::BETO);
        $this->registerRoutine(self::TORSO, self::ANA, 'Torso');
        $this->registerRoutine(self::PIERNA, self::ANA, 'Pierna');
        $this->registerRoutine(self::DE_BETO, self::BETO, 'De Beto');
    }

    /** Un repositorio sin ninguna sesión en curso. */
    abstract protected function createRepository(): WorkoutInProgressRepositoryInterface;

    /** Que el dueño exista donde haga falta (en MySQL, la clave foránea pide una fila en users). */
    abstract protected function registerOwner(string $ownerId): void;

    /** Que la rutina exista donde haga falta (en MySQL, la clave foránea de la sesión en curso). */
    abstract protected function registerRoutine(string $routineId, string $ownerId, string $name): void;

    /** @param list<MarkedSet> $marked */
    protected static function inProgress(string $id, string $owner, string $routine, array $marked = [], int $version = 1, string $start = '2026-12-14 17:00:00'): WorkoutInProgress
    {
        return WorkoutInProgress::reconstitute(
            WorkoutId::fromString($id), OwnerId::fromString($owner), RoutineId::fromString($routine),
            WorkoutStart::fromStored($start), $marked, $version,
        );
    }

    protected static function mark(int $entry, int $set, Side $side = Side::Both, string $exercise = self::PRESS, ?int $reps = null, int|float|null $kg = null): MarkedSet
    {
        return new MarkedSet($entry, ExerciseId::fromString($exercise), new CompletedSet(
            $set, $side, $reps === null ? null : RepCount::create($reps), $kg === null ? null : Weight::fromKg($kg),
        ));
    }

    /** @return list<string> "entrada serie lado ejercicio reps peso" (peso en centésimas) */
    protected static function marks(WorkoutInProgress $workout): array
    {
        return array_map(static fn(MarkedSet $m) => sprintf(
            '%d %d %s %s %s %s', $m->entry(), $m->set()->setIndex(), $m->set()->side()->value,
            $m->exerciseId()->value() === self::PRESS ? 'press' : 'curl',
            $m->set()->reps()?->value() ?? '-', $m->set()->weight()?->hundredths() ?? '-',
        ), $workout->marked());
    }

    protected function findOf(string $owner): ?WorkoutInProgress
    {
        return $this->inProgress->findByOwner(OwnerId::fromString($owner));
    }

    #[Test]
    public function without_one_there_is_nothing_in_progress(): void
    {
        self::assertNull($this->findOf(self::ANA));
    }

    #[Test]
    public function an_added_one_comes_back_whole_with_its_marks_in_order(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [
            self::mark(1, 0, Side::Right, self::CURL, 9, 12.5),
            self::mark(0, 2, Side::Both, self::PRESS, null, 60),
            self::mark(1, 0, Side::Left, self::CURL, 10),
        ]));

        $found = $this->findOf(self::ANA);

        self::assertNotNull($found);
        self::assertSame(self::W1, $found->id()->value());
        self::assertSame(self::ANA, $found->ownerId()->value());
        self::assertSame(self::TORSO, $found->routineId()->value());
        self::assertSame('2026-12-14 17:00:00', $found->startedAt()->value()->format('Y-m-d H:i:s'));
        self::assertSame('UTC', $found->startedAt()->value()->getTimezone()->getName());
        self::assertSame(1, $found->version());
        self::assertSame(['0 2 both press - 6000', '1 0 left curl 10 -', '1 0 right curl 9 1250'], self::marks($found));
    }

    #[Test]
    public function the_one_of_another_owner_is_not_seen(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO));

        self::assertNull($this->findOf(self::BETO));
    }

    #[Test]
    public function an_owner_has_one_at_most_and_a_second_one_is_a_conflict(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0)]));

        $thrown = $this->catchFrom(fn() => $this->inProgress->add(self::inProgress(self::W2, self::ANA, self::PIERNA)));

        self::assertInstanceOf(WorkoutInProgressConflictException::class, $thrown);
        $found = $this->findOf(self::ANA);
        self::assertSame(self::W1, $found?->id()->value());
        self::assertSame(['0 0 both press - -'], self::marks($found));
    }

    /** El id lo elige el cliente: uno que ya usa la sesión en curso de otro usuario no se guarda ni toca la suya. */
    #[Test]
    public function an_id_used_by_the_one_of_another_owner_is_client_input(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0)]));

        $thrown = $this->catchFrom(fn() => $this->inProgress->add(self::inProgress(self::W1, self::BETO, self::DE_BETO)));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertNull($this->findOf(self::BETO));
        self::assertSame(['0 0 both press - -'], self::marks($this->findOf(self::ANA) ?? self::fail('la de Ana sigue')));
    }

    #[Test]
    public function an_update_from_the_expected_version_saves_the_new_marks_and_version(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0), self::mark(0, 1)]));
        $workout = $this->findOf(self::ANA) ?? self::fail('falta la sesión en curso');
        $workout->replaceMarks([self::mark(1, 0, Side::Left, self::CURL, 8, 10)]);

        $saved = $this->inProgress->update($workout, 1);

        self::assertTrue($saved);
        $found = $this->findOf(self::ANA);
        self::assertSame(2, $found?->version());
        self::assertSame(['1 0 left curl 8 1000'], self::marks($found));
        self::assertSame('2026-12-14 17:00:00', $found->startedAt()->value()->format('Y-m-d H:i:s'));
    }

    /** MySQL cuenta las filas que cambian: sin subir la versión, un UPDATE que sí encuentra la fila diría que no. */
    #[Test]
    public function an_update_without_raising_the_version_is_a_programming_error(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0)]));

        $thrown = $this->catchFrom(fn() => $this->inProgress->update(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 1)]), 1));

        self::assertInstanceOf(\LogicException::class, $thrown);
        self::assertSame(['0 0 both press - -'], self::marks($this->findOf(self::ANA) ?? self::fail('sigue')));
    }

    #[Test]
    public function an_update_from_another_version_saves_nothing(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0)], 3));
        // Parte de la 4 y quiere dejar la 5: con una versión nueva igual a la guardada, MySQL no contaría la fila como
        // cambiada aunque el WHERE no mirara la versión, y el test no probaría nada.
        $stale = self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 1)], 5);

        $saved = $this->inProgress->update($stale, 4);

        self::assertFalse($saved);
        $found = $this->findOf(self::ANA);
        self::assertSame(3, $found?->version());
        self::assertSame(['0 0 both press - -'], self::marks($found));
    }

    #[Test]
    public function an_update_of_one_that_is_gone_saves_nothing(): void
    {
        $saved = $this->inProgress->update(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0)], 2), 1);

        self::assertFalse($saved);
        self::assertNull($this->findOf(self::ANA));
    }

    #[Test]
    public function an_update_with_another_owner_does_not_touch_it(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0)]));

        $saved = $this->inProgress->update(self::inProgress(self::W1, self::BETO, self::TORSO, [self::mark(0, 1)], 2), 1);

        self::assertFalse($saved);
        self::assertSame(['0 0 both press - -'], self::marks($this->findOf(self::ANA) ?? self::fail('la de Ana sigue')));
        self::assertNull($this->findOf(self::BETO));
    }

    #[Test]
    public function a_deleted_one_is_gone_and_the_owner_can_start_another(): void
    {
        $workout = self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0)]);
        $this->inProgress->add($workout);

        $this->inProgress->delete($workout);
        $this->inProgress->delete($workout);

        $afterDelete = $this->findOf(self::ANA);
        $this->inProgress->add(self::inProgress(self::W2, self::ANA, self::PIERNA));
        $another = $this->findOf(self::ANA);

        self::assertNull($afterDelete);
        self::assertSame(self::W2, $another?->id()->value());
    }

    #[Test]
    public function deleting_with_another_owner_does_not_touch_it(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [self::mark(0, 0)]));

        $this->inProgress->delete(self::inProgress(self::W1, self::BETO, self::TORSO));

        self::assertSame(['0 0 both press - -'], self::marks($this->findOf(self::ANA) ?? self::fail('la de Ana sigue')));
    }
}
