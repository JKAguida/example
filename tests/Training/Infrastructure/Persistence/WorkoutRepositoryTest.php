<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Persistence;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Infrastructure\Persistence\WorkoutRepository;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Training\Domain\Repository\WorkoutRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de las sesiones, contra la base de tests. Hereda el contrato (que pasa también el fake)
 * y añade lo que solo hace MySQL: en qué columnas queda cada dato, las claves foráneas (la rutina borrada deja la
 * sesión sin rutina; la cuenta borrada se lleva sus sesiones) y qué pasa con filas que no cumplen las reglas.
 */
#[CoversClass(WorkoutRepository::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
final class WorkoutRepositoryTest extends WorkoutRepositoryContractTestCase
{
    private const ROWS = 'SELECT workoutId, ownerId, routineId, routineName, startedAt, endedAt FROM training_workouts ORDER BY workoutId';

    private PDO $pdo;

    protected function createRepository(): WorkoutRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new WorkoutRepository($this->pdo);
    }

    protected function registerOwner(string $ownerId): void
    {
        Rows::user($this->pdo, $ownerId, $ownerId . '@example.com');
    }

    protected function registerRoutine(string $routineId, string $ownerId, string $name): void
    {
        // La clave foránea solo pide la fila de la rutina; sus entradas no hacen falta aquí.
        Rows::write($this->pdo, 'INSERT INTO training_routines (routineId, ownerId, name) VALUES (:id, :owner, :name)', [
            'id' => $routineId, 'owner' => $ownerId, 'name' => $name,
        ]);
    }

    #[Test]
    public function a_workout_is_a_row_with_its_dates_in_utc_to_the_second(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:22:10'));

        self::assertSame([[
            'workoutId' => self::W1,
            'ownerId' => self::ANA,
            'routineId' => self::TORSO,
            'routineName' => 'Torso',
            'startedAt' => '2026-12-07 16:30:00',
            'endedAt' => '2026-12-07 17:22:10',
        ]], Rows::read($this->pdo, self::ROWS));
        // La sesión de MySQL va en UTC (MySqlConnection): el instante guardado es el que mandó la app.
        self::assertSame(
            [['ts' => (string) (new \DateTimeImmutable('2026-12-07 16:30:00', new \DateTimeZone('UTC')))->getTimestamp()]],
            Rows::read($this->pdo, 'SELECT CAST(UNIX_TIMESTAMP(startedAt) AS CHAR) AS ts FROM training_workouts'),
        );
    }

    #[Test]
    public function deleting_the_routine_keeps_the_workout_without_routine(): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));

        $this->pdo->prepare('DELETE FROM training_routines WHERE routineId = :id')->execute(['id' => self::TORSO]);

        $found = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);
        self::assertCount(1, $found);
        self::assertNull($found[0]->routineId());
        self::assertSame('Torso', $found[0]->routineName()->value());
    }

    #[Test]
    public function deleting_the_account_deletes_its_workouts(): void
    {
        // Sin rutinas: una cuenta con rutinas no se puede borrar a mano (ver RoutineRepositoryTest).
        $this->workouts->save(self::workout(self::W1, self::ANA, null, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));
        $this->workouts->save(self::workout(self::W4, self::BETO, self::DE_BETO, 'Pierna', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));
        $this->pdo->exec('DELETE FROM training_routines WHERE ownerId = ' . $this->pdo->quote(self::ANA));

        $this->pdo->prepare('DELETE FROM users WHERE userId = :id')->execute(['id' => self::ANA]);

        self::assertSame(1, Rows::count($this->pdo, 'training_workouts'), 'queda solo la de Beto');
    }

    #[Test]
    public function a_workout_of_a_routine_that_does_not_exist_is_refused_by_the_foreign_key(): void
    {
        $thrown = $this->catchFrom(fn() => $this->workouts->save(
            self::workout(self::W1, self::ANA, '019aff3e-7c3d-7e4f-8a51-0000000000a9', 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:00:00')
        ));

        self::assertInstanceOf(PDOException::class, $thrown);
        self::assertSame(1452, $thrown->errorInfo[1] ?? null);
    }

    #[Test]
    #[DataProvider('corruptedRows')]
    public function a_stored_workout_that_breaks_the_rules_is_corrupted_data(string $sql): void
    {
        $this->workouts->save(self::workout(self::W1, self::ANA, self::TORSO, 'Torso', '2026-12-07 16:30:00', '2026-12-07 17:00:00'));
        $this->pdo->exec($sql);

        $thrown = $this->catchFrom(fn() => $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
    }

    /** @return array<string, array{string}> */
    public static function corruptedRows(): array
    {
        return [
            'el fin antes del inicio' => ["UPDATE training_workouts SET endedAt = '2026-12-07 16:00:00'"],
            'más de seis horas'       => ["UPDATE training_workouts SET endedAt = '2026-12-07 23:00:00'"],
            'nombre vacío'            => ["UPDATE training_workouts SET routineName = ''"],
            'id que no es v7'         => ["UPDATE training_workouts SET workoutId = '019aff3e-7c3d-4e4f-8a51-0000000000c1'"],
        ];
    }
}
