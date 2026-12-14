<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Persistence;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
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
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Domain\ValueObject\WorkoutStart;
use App\Training\Infrastructure\Persistence\WorkoutInProgressRepository;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Training\Domain\Repository\WorkoutInProgressRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de las sesiones en curso, contra la base de tests. Hereda el contrato (que pasa también el
 * fake) y añade lo que solo hace MySQL: en qué columnas queda cada dato, las claves foráneas (borrar la rutina o la
 * cuenta se lleva la sesión en curso con sus casillas) y qué pasa con filas que no cumplen las reglas.
 */
#[CoversClass(WorkoutInProgressRepository::class)]
#[UsesClass(WorkoutInProgress::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutStart::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(MarkedSet::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Weight::class)]
#[UsesClass(Side::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(WorkoutInProgressConflictException::class)]
#[UsesClass(InvalidInputException::class)]
final class WorkoutInProgressRepositoryTest extends WorkoutInProgressRepositoryContractTestCase
{
    private PDO $pdo;

    protected function createRepository(): WorkoutInProgressRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new WorkoutInProgressRepository($this->pdo);
    }

    protected function registerOwner(string $ownerId): void
    {
        Rows::user($this->pdo, $ownerId, $ownerId . '@example.com');
    }

    protected function registerRoutine(string $routineId, string $ownerId, string $name): void
    {
        Rows::write($this->pdo, 'INSERT INTO training_routines (routineId, ownerId, name) VALUES (:id, :owner, :name)', [
            'id' => $routineId, 'owner' => $ownerId, 'name' => $name,
        ]);
    }

    private function addWithMarks(): void
    {
        $this->inProgress->add(self::inProgress(self::W1, self::ANA, self::TORSO, [
            self::mark(1, 0, Side::Right, self::CURL, 9, 12.5),
            self::mark(0, 2),
        ], 1, '2026-12-14 17:00:05'));
    }

    #[Test]
    public function the_workout_and_its_marks_are_rows_of_their_own_tables(): void
    {
        $this->addWithMarks();

        self::assertSame([[
            'workoutId' => self::W1, 'ownerId' => self::ANA, 'routineId' => self::TORSO, 'startedAt' => '2026-12-14 17:00:05', 'version' => '1',
        ]], Rows::read($this->pdo, 'SELECT workoutId, ownerId, routineId, startedAt, CAST(version AS CHAR) AS version FROM training_workouts_in_progress'));
        self::assertSame([
            ['position' => '0', 'setIndex' => '2', 'side' => 'both', 'exerciseId' => self::PRESS, 'reps' => null, 'weightKg' => null],
            ['position' => '1', 'setIndex' => '0', 'side' => 'right', 'exerciseId' => self::CURL, 'reps' => '9', 'weightKg' => '12.50'],
        ], Rows::read($this->pdo, 'SELECT position, setIndex, side, exerciseId, reps, weightKg FROM training_workout_in_progress_sets ORDER BY position'));
    }

    #[Test]
    public function an_update_replaces_the_rows_of_the_marks(): void
    {
        $this->addWithMarks();
        $workout = $this->findOf(self::ANA) ?? self::fail('falta');
        $workout->replaceMarks([self::mark(0, 0)]);

        $this->inProgress->update($workout, 1);

        self::assertSame([['position' => '0', 'setIndex' => '0', 'side' => 'both']],
            Rows::read($this->pdo, 'SELECT position, setIndex, side FROM training_workout_in_progress_sets'));
    }

    /** Ya no se podría terminar (RecordWorkout pide la rutina): se va con ella. */
    #[Test]
    public function deleting_the_routine_deletes_its_workout_in_progress_and_marks(): void
    {
        $this->addWithMarks();

        $this->pdo->prepare('DELETE FROM training_routines WHERE routineId = :id')->execute(['id' => self::TORSO]);

        self::assertNull($this->findOf(self::ANA));
        self::assertSame(0, Rows::count($this->pdo, 'training_workout_in_progress_sets'));
    }

    #[Test]
    public function deleting_the_account_deletes_its_workout_in_progress(): void
    {
        $this->addWithMarks();
        $this->inProgress->add(self::inProgress(self::W2, self::BETO, self::DE_BETO));

        $this->pdo->prepare('DELETE FROM users WHERE userId = :id')->execute(['id' => self::ANA]);

        self::assertSame(1, Rows::count($this->pdo, 'training_workouts_in_progress'), 'queda solo la de Beto');
        self::assertSame(0, Rows::count($this->pdo, 'training_workout_in_progress_sets'));
    }

    /**
     * Las casillas no apuntan a training_exercises: un ejercicio que se quitó de la rutina mientras se entrenaba se
     * puede borrar aunque una sesión en curso lo tenga marcado.
     */
    #[Test]
    public function an_exercise_marked_in_a_workout_in_progress_can_still_be_deleted(): void
    {
        Rows::write($this->pdo, 'INSERT INTO training_exercises (exerciseId, ownerId, name) VALUES (:id, :owner, :name)', [
            'id' => self::CURL, 'owner' => self::ANA, 'name' => 'Curl',
        ]);
        $this->addWithMarks();

        $this->pdo->prepare('DELETE FROM training_exercises WHERE exerciseId = :id')->execute(['id' => self::CURL]);

        self::assertSame(0, Rows::count($this->pdo, 'training_exercises'));
        self::assertCount(2, $this->findOf(self::ANA)?->marked() ?? []);
    }

    #[Test]
    #[DataProvider('corruptedRows')]
    public function a_stored_row_that_breaks_the_rules_is_corrupted_data(string $sql): void
    {
        $this->addWithMarks();
        $this->pdo->exec($sql);

        $thrown = $this->catchFrom(fn() => $this->findOf(self::ANA));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
    }

    /** @return array<string, array{string}> */
    public static function corruptedRows(): array
    {
        return [
            'versión 0'                 => ["UPDATE training_workouts_in_progress SET version = 0"],
            'cero repeticiones'         => ["UPDATE training_workout_in_progress_sets SET reps = 0 WHERE side = 'right'"],
            'peso cero'                 => ["UPDATE training_workout_in_progress_sets SET weightKg = 0 WHERE side = 'right'"],
            'ejercicio que no es v7'    => ["UPDATE training_workout_in_progress_sets SET exerciseId = 'no-es-un-uuid' WHERE side = 'both'"],
        ];
    }
}
