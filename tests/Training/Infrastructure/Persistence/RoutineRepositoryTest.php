<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Persistence;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Exception\ExerciseInUseException;
use App\Training\Domain\Exception\RoutineNameAlreadyExistsException;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Infrastructure\Persistence\ExerciseRepository;
use App\Training\Infrastructure\Persistence\RoutineRepository;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Training\Domain\Repository\RoutineRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de las rutinas, contra la base de tests. Hereda el contrato (que pasa también el fake)
 * y añade lo que solo hace MySQL: en qué columnas queda cada entrada, las claves foráneas (con users, con las
 * rutinas y con los ejercicios), qué índice dispara el nombre repetido y qué pasa con filas que no cumplen
 * las reglas.
 */
#[CoversClass(RoutineRepository::class)]
#[CoversClass(ExerciseRepository::class)]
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
#[UsesClass(Weight::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(RoutineNameAlreadyExistsException::class)]
#[UsesClass(ExerciseInUseException::class)]
#[UsesClass(EnvironmentLoader::class)]
final class RoutineRepositoryTest extends RoutineRepositoryContractTestCase
{
    private const ENTRIES = 'SELECT routineId, position, exerciseId, sets, repsMin, repsMax, weightKg FROM training_routine_entries ORDER BY routineId, position';

    private PDO $pdo;

    protected function createRepository(): RoutineRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new RoutineRepository($this->pdo);
    }

    protected function registerOwner(string $ownerId): void
    {
        Rows::user($this->pdo, $ownerId, $ownerId . '@example.com');
    }

    protected function registerExercise(string $exerciseId, string $ownerId): void
    {
        Rows::write($this->pdo, 'INSERT INTO training_exercises (exerciseId, ownerId, name) VALUES (:id, :owner, :name)', [
            'id' => $exerciseId, 'owner' => $ownerId, 'name' => 'Ejercicio ' . substr($exerciseId, -2),
        ]);
    }

    #[Test]
    public function each_entry_is_a_row_with_its_position_and_the_weight_as_a_two_decimal_number(): void
    {
        $this->routines->save(Routine::create(
            RoutineId::fromString(self::PIERNA),
            OwnerId::fromString(self::ANA),
            RoutineName::create('Pierna'),
            RoutineEntries::create([
                new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(4), RepRange::create(8, 12), Weight::fromKg(22.5)),
                new RoutineEntry(ExerciseId::fromString(self::DOMINADAS), Sets::create(3), RepRange::create(5, 5), null),
                new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(1), RepRange::create(1, 100), Weight::fromKg(0.01)),
            ]),
        ));

        self::assertEquals(
            [
                ['routineId' => self::PIERNA, 'position' => 0, 'exerciseId' => self::PRESS, 'sets' => 4, 'repsMin' => 8, 'repsMax' => 12, 'weightKg' => '22.50'],
                ['routineId' => self::PIERNA, 'position' => 1, 'exerciseId' => self::DOMINADAS, 'sets' => 3, 'repsMin' => 5, 'repsMax' => 5, 'weightKg' => null],
                ['routineId' => self::PIERNA, 'position' => 2, 'exerciseId' => self::PRESS, 'sets' => 1, 'repsMin' => 1, 'repsMax' => 100, 'weightKg' => '0.01'],
            ],
            Rows::read($this->pdo, self::ENTRIES),
        );
    }

    /** El nombre repetido es el índice único (ownerId, name); la lista guardada no se toca y PDO no se encadena. */
    #[Test]
    public function a_repeated_name_is_stopped_by_the_unique_key_without_touching_the_entries(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));
        $this->routines->save(self::routine(self::TORSO, self::ANA, 'Torso', [self::PRESS, self::DOMINADAS]));

        $thrown = $this->catchFrom(fn() => $this->routines->save(self::routine(self::TORSO, self::ANA, 'pierna', [self::DOMINADAS])));

        self::assertInstanceOf(RoutineNameAlreadyExistsException::class, $thrown);
        self::assertStringContainsString('UQK_training_routines_owner_name', $thrown->getMessage());
        self::assertNull($thrown->getPrevious(), 'el mensaje de PDO copia el nombre: no tiene que llegar al log');
        self::assertSame(3, Rows::count($this->pdo, 'training_routine_entries'), 'las 1 + 2 entradas de antes');
        self::assertSame(
            [self::PRESS, self::DOMINADAS],
            array_column(self::describe($this->routines->findByIdAndOwner(RoutineId::fromString(self::TORSO), OwnerId::fromString(self::ANA)) ?? self::fail('falta Torso')), 0),
        );
    }

    #[Test]
    public function deleting_a_routine_deletes_its_entries(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS, self::DOMINADAS]));

        $this->routines->delete(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));

        self::assertSame(0, Rows::count($this->pdo, 'training_routine_entries'));
    }

    /** ON DELETE RESTRICT: un ejercicio en uso no se borra; el adaptador de ejercicios lo traduce, sin nombres. */
    #[Test]
    public function an_exercise_used_by_an_entry_cannot_be_deleted(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::DOMINADAS]));
        $dominadas = (new ExerciseRepository($this->pdo))->findByIdAndOwner(ExerciseId::fromString(self::DOMINADAS), OwnerId::fromString(self::ANA));
        self::assertNotNull($dominadas);

        $thrown = $this->catchFrom(fn() => (new ExerciseRepository($this->pdo))->delete($dominadas));

        self::assertInstanceOf(ExerciseInUseException::class, $thrown);
        self::assertSame(['routines' => []], $thrown->context());
        self::assertNull($thrown->getPrevious());
        self::assertSame(1, Rows::count($this->pdo, 'training_routine_entries'));
    }

    /**
     * Solo la clave foránea de las entradas es "en uso": un 1451 de otra (aquí una tabla puesta para el test)
     * sigue siendo un error de la base, no un 409 con nombres de rutinas inventados.
     */
    #[Test]
    public function a_foreign_key_from_another_table_is_not_in_use(): void
    {
        $press = (new ExerciseRepository($this->pdo))->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA));
        self::assertNotNull($press);
        $this->pdo->exec('CREATE TABLE test_other_reference (exerciseId CHAR(36) NOT NULL,
            CONSTRAINT FK_test_other_reference FOREIGN KEY (exerciseId) REFERENCES training_exercises(exerciseId))
            ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        try {
            Rows::write($this->pdo, 'INSERT INTO test_other_reference (exerciseId) VALUES (:id)', ['id' => self::PRESS]);
            $thrown = $this->catchFrom(fn() => (new ExerciseRepository($this->pdo))->delete($press));
        } finally {
            $this->pdo->exec('DROP TABLE test_other_reference');
        }

        self::assertInstanceOf(PDOException::class, $thrown);
        self::assertSame(1451, $thrown->errorInfo[1] ?? null);
    }

    /** Solo el índice (dueño, nombre) es "nombre repetido": un 1062 de otro índice sigue siendo un error de la base. */
    #[Test]
    public function a_duplicate_on_another_unique_key_is_not_a_repeated_name(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));
        $this->pdo->exec('ALTER TABLE training_routines ADD CONSTRAINT UQK_test_name_only UNIQUE KEY (name)');

        try {
            $thrown = $this->catchFrom(fn() => $this->routines->save(self::routine(self::DE_BETO, self::BETO, 'Pierna', [self::REMO_DE_BETO])));
        } finally {
            $this->pdo->exec('ALTER TABLE training_routines DROP INDEX UQK_test_name_only');
        }

        self::assertInstanceOf(PDOException::class, $thrown);
        self::assertSame(1062, $thrown->errorInfo[1] ?? null);
    }

    /** Las entradas no pueden nombrar un ejercicio que no existe (lo mira antes el caso de uso). */
    #[Test]
    public function an_entry_with_an_exercise_that_does_not_exist_is_refused_by_the_foreign_key(): void
    {
        $thrown = $this->catchFrom(fn() => $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::UNKNOWN])));

        self::assertInstanceOf(PDOException::class, $thrown);
    }

    /**
     * Borrar a mano una cuenta con rutinas (la app no tiene esa función). MySQL no lo permite: la cascada
     * users → ejercicios choca con el RESTRICT de entradas → ejercicio antes de que la de users → rutinas →
     * entradas las quite. Se mantiene el RESTRICT (decisión del 2026-12-07): quien borre una cuenta a mano
     * borra antes sus rutinas. Sin rutinas, la cuenta se borra con sus ejercicios.
     */
    #[Test]
    public function an_account_with_routines_cannot_be_deleted_until_its_routines_are(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS, self::DOMINADAS]));
        $deleteAna = fn() => $this->pdo->prepare('DELETE FROM users WHERE userId = :id')->execute(['id' => self::ANA]);

        $thrown = $this->catchFrom($deleteAna);

        self::assertInstanceOf(PDOException::class, $thrown);
        self::assertSame(1451, $thrown->errorInfo[1] ?? null);
        self::assertSame(1, Rows::count($this->pdo, 'training_routines'));
        self::assertSame(3, Rows::count($this->pdo, 'training_exercises'));

        $this->pdo->exec('DELETE FROM training_routines');
        $deleteAna();

        self::assertSame(1, Rows::count($this->pdo, 'training_exercises'), 'queda solo el de Beto');
    }

    #[Test]
    #[DataProvider('corruptedRows')]
    public function a_stored_routine_that_breaks_the_rules_is_corrupted_data(string $sql): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));
        $this->pdo->exec($sql);

        $thrown = $this->catchFrom(fn() => $this->routines->findByIdAndOwner(RoutineId::fromString(self::PIERNA), OwnerId::fromString(self::ANA)));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
    }

    /** @return array<string, array{string}> */
    public static function corruptedRows(): array
    {
        return [
            'sin entradas'          => ['DELETE FROM training_routine_entries'],
            'cero series'           => ['UPDATE training_routine_entries SET sets = 0'],
            'mínimo mayor que máximo' => ['UPDATE training_routine_entries SET repsMin = 20, repsMax = 10'],
            'peso cero'             => ['UPDATE training_routine_entries SET weightKg = 0'],
            'nombre vacío'          => ["UPDATE training_routines SET name = ''"],
        ];
    }

    /** El listado lee las entradas con otra consulta: una corrupta también se detecta ahí. */
    #[Test]
    public function a_corrupted_entry_is_also_detected_through_the_list(): void
    {
        $this->routines->save(self::routine(self::PIERNA, self::ANA, 'Pierna', [self::PRESS]));
        $this->pdo->exec('UPDATE training_routine_entries SET sets = 21');

        $thrown = $this->catchFrom(fn() => $this->routines->findAllByOwner(OwnerId::fromString(self::ANA)));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
        self::assertInstanceOf(InvalidInputException::class, $thrown->getPrevious());
    }
}
