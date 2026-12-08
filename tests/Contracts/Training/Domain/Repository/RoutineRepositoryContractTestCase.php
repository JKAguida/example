<?php

declare(strict_types=1);

namespace Tests\Contracts\Training\Domain\Repository;

use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Exception\RoutineNameAlreadyExistsException;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Weight;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de RoutineRepositoryInterface: los mismos casos contra el adaptador de MySQL
 * (RoutineRepositoryTest) y contra el fake (InMemoryRoutineRepositoryTest).
 *
 * Lo que se fija: toda lectura es "de este dueño"; la rutina vuelve entera, con sus entradas en orden y sus
 * números; guardar un id que ya existe cambia el nombre y sustituye la lista sin cambiar el dueño; el nombre
 * no se repite entre las rutinas de un dueño (sin distinguir mayúsculas); y qué rutinas usan un ejercicio.
 *
 * Como en el de ejercicios, el orden del listado solo se fija con nombres sin tildes.
 */
abstract class RoutineRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';
    protected const DOMINADAS = '019aff3e-7c3d-7e4f-8a51-000000000002';
    protected const REMO_DE_BETO = '019aff3e-7c3d-7e4f-8a51-000000000003';
    protected const PIERNA = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    protected const TORSO = '019aff3e-7c3d-7e4f-8a51-0000000000a2';
    protected const DE_BETO = '019aff3e-7c3d-7e4f-8a51-0000000000a3';
    protected const UNKNOWN = '019aff3e-7c3d-7e4f-8a51-0000000000a9';

    protected RoutineRepositoryInterface $routines;

    protected function setUp(): void
    {
        $this->routines = $this->createRepository();
        $this->registerOwner(self::ANA);
        $this->registerOwner(self::BETO);
        $this->registerExercise(self::PRESS, self::ANA);
        $this->registerExercise(self::DOMINADAS, self::ANA);
        $this->registerExercise(self::REMO_DE_BETO, self::BETO);
    }

    /** Un repositorio sin ninguna rutina guardada. */
    abstract protected function createRepository(): RoutineRepositoryInterface;

    /** Que el dueño exista donde haga falta (en MySQL, la clave foránea pide una fila en users). */
    abstract protected function registerOwner(string $ownerId): void;

    /** Que el ejercicio exista donde haga falta (en MySQL, la clave foránea de las entradas). */
    abstract protected function registerExercise(string $exerciseId, string $ownerId): void;

    #[Test]
    public function it_finds_nothing_for_an_id_that_was_not_saved(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));

        self::assertNull($this->routines->findByIdAndOwner(RoutineId::fromString(self::UNKNOWN), OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function a_saved_routine_comes_back_with_its_entries_in_order_and_their_numbers(): void
    {
        $this->routines->save(Routine::create(
            RoutineId::fromString(self::PIERNA),
            OwnerId::fromString(self::ANA),
            RoutineName::create('Pierna'),
            RoutineEntries::create([
                new RoutineEntry(ExerciseId::fromString(self::DOMINADAS), Sets::create(3), RepRange::create(5, 5), null),
                new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(4), RepRange::create(8, 12), Weight::fromKg(22.5)),
                new RoutineEntry(ExerciseId::fromString(self::DOMINADAS), Sets::create(2), RepRange::create(10, 15), Weight::fromKg(1000)),
            ]),
        ));

        $found = $this->routines->findByIdAndOwner(RoutineId::fromString(self::PIERNA), OwnerId::fromString(self::ANA));

        self::assertNotNull($found);
        self::assertSame(self::PIERNA, $found->id()->value());
        self::assertSame(self::ANA, $found->ownerId()->value());
        self::assertSame('Pierna', $found->name()->value());
        self::assertSame(
            [
                [self::DOMINADAS, 3, 5, 5, null],
                [self::PRESS, 4, 8, 12, 2250],
                [self::DOMINADAS, 2, 10, 15, 100000],
            ],
            self::describe($found),
        );
    }

    #[Test]
    public function another_owner_does_not_find_it(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));

        self::assertNull($this->routines->findByIdAndOwner(RoutineId::fromString(self::PIERNA), OwnerId::fromString(self::BETO)));
    }

    #[Test]
    public function the_list_has_only_the_routines_of_the_owner_by_name_ignoring_case_with_their_entries(): void
    {
        $this->routines->save(self::routine(self::TORSO, self::ANA, 'torso', [self::DOMINADAS, self::PRESS, self::DOMINADAS]));
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS, self::DOMINADAS]));
        $this->routines->save(self::routine(self::DE_BETO, self::BETO, 'Espalda', [self::REMO_DE_BETO]));

        $mine = $this->routines->findAllByOwner(OwnerId::fromString(self::ANA));

        self::assertSame(['Pierna', 'torso'], array_map(static fn(Routine $r) => $r->name()->value(), $mine));
        self::assertSame([self::PRESS, self::DOMINADAS], array_column(self::describe($mine[0]), 0));
        self::assertSame([self::DOMINADAS, self::PRESS, self::DOMINADAS], array_column(self::describe($mine[1]), 0));
    }

    #[Test]
    public function saving_an_existing_id_renames_it_and_replaces_the_whole_list(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS, self::DOMINADAS, self::PRESS]));

        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna pesada', [self::DOMINADAS]));

        $found = $this->routines->findByIdAndOwner(RoutineId::fromString(self::PIERNA), OwnerId::fromString(self::ANA));
        self::assertNotNull($found);
        self::assertSame('Pierna pesada', $found->name()->value());
        self::assertSame([self::DOMINADAS], array_column(self::describe($found), 0));
        self::assertCount(1, $this->routines->findAllByOwner(OwnerId::fromString(self::ANA)));
    }

    /** Defensa en profundidad: aunque llegue con otro dueño, una rutina guardada conserva el suyo. */
    #[Test]
    public function saving_an_existing_id_never_moves_it_to_another_owner(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));

        $this->routines->save(self::routine(self::PIERNA, self::BETO, 'Robada', [self::PRESS]));

        self::assertNull($this->routines->findByIdAndOwner(RoutineId::fromString(self::PIERNA), OwnerId::fromString(self::BETO)));
        self::assertNotNull($this->routines->findByIdAndOwner(RoutineId::fromString(self::PIERNA), OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function a_new_routine_with_a_name_the_owner_uses_in_another_case_is_rejected_and_nothing_changes(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));

        $thrown = $this->catchFrom(fn() => $this->routines->save(self::routine(self::TORSO, self::ANA, 'PIERNA', [self::DOMINADAS])));

        self::assertInstanceOf(RoutineNameAlreadyExistsException::class, $thrown);
        self::assertNull($this->routines->findByIdAndOwner(RoutineId::fromString(self::TORSO), OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function renaming_to_the_name_of_another_of_its_routines_is_rejected(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));
        $this->routines->save(self::routine(self::TORSO, self::ANA, 'Torso', [self::PRESS]));

        $thrown = $this->catchFrom(fn() => $this->routines->save(self::routine(self::TORSO, self::ANA, 'pierna', [self::PRESS])));

        self::assertInstanceOf(RoutineNameAlreadyExistsException::class, $thrown);
    }

    #[Test]
    public function changing_only_the_case_of_its_own_name_and_another_owner_using_it_are_allowed(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));

        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'PIERNA', [self::PRESS]));
        $this->routines->save(self::routine(self::DE_BETO, self::BETO, 'Pierna', [self::REMO_DE_BETO]));

        self::assertSame('PIERNA', $this->routines->findByIdAndOwner(RoutineId::fromString(self::PIERNA), OwnerId::fromString(self::ANA))?->name()->value());
        self::assertNotNull($this->routines->findByIdAndOwner(RoutineId::fromString(self::DE_BETO), OwnerId::fromString(self::BETO)));
    }

    #[Test]
    public function delete_removes_only_that_routine_and_not_one_of_another_owner(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));
        $this->routines->save(self::routine(self::TORSO, self::ANA, 'Torso', [self::PRESS]));

        $this->routines->delete(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));
        $this->routines->delete(self::routine(self::TORSO, self::BETO, 'Torso', [self::PRESS]));

        self::assertSame(['Torso'], array_map(static fn(Routine $r) => $r->name()->value(), $this->routines->findAllByOwner(OwnerId::fromString(self::ANA))));
    }

    #[Test]
    public function the_routines_using_an_exercise_come_by_name_once_each_and_only_from_the_owner(): void
    {
        $this->routines->save(self::routine(self::TORSO, self::ANA, 'Torso', [self::PRESS, self::DOMINADAS, self::PRESS]));
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::DOMINADAS, self::PRESS]));

        self::assertSame(['Pierna', 'Torso'], $this->routines->routineNamesUsing(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA)));
        self::assertSame([], $this->routines->routineNamesUsing(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::BETO)));
        self::assertSame([], $this->routines->routineNamesUsing(ExerciseId::fromString(self::REMO_DE_BETO), OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function after_editing_a_routine_an_exercise_it_no_longer_has_is_not_in_use(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS, self::DOMINADAS]));

        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::DOMINADAS]));

        self::assertSame([], $this->routines->routineNamesUsing(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA)));
    }

    /** @param list<string> $exerciseIds */
    protected static function routine(string $id, string $owner, string $name, array $exerciseIds): Routine
    {
        return Routine::reconstitute(
            RoutineId::fromString($id),
            OwnerId::fromString($owner),
            RoutineName::create($name),
            RoutineEntries::create(array_map(
                static fn(string $e) => new RoutineEntry(ExerciseId::fromString($e), Sets::create(3), RepRange::create(8, 12), null),
                $exerciseIds,
            )),
        );
    }

    /** @return list<array{string, int, int, int, ?int}> ejercicio, series, mínimo, máximo y peso en centésimas */
    protected static function describe(Routine $routine): array
    {
        return array_map(
            static fn(RoutineEntry $e) => [$e->exerciseId()->value(), $e->sets()->value(), $e->reps()->min(), $e->reps()->max(), $e->weight()?->hundredths()],
            $routine->entries()->all(),
        );
    }
}
