<?php

namespace App\Training\Infrastructure\Persistence;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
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
use PDO;
use PDOException;

/**
 * Las sesiones en curso en training_workouts_in_progress y sus casillas en training_workout_in_progress_sets. Fechas
 * como texto sin zona, con la conexión en UTC (MySqlConnection), como WorkoutRepository.
 *
 * Con las emulated prepares de PDO los números llegan como texto ("3"), y DECIMAL siempre ("22.50").
 *
 * @phpstan-type InProgressRow array{workoutId:string,ownerId:string,routineId:string,startedAt:string,version:int|string}
 * @phpstan-type SetRow array{position:int|string,setIndex:int|string,side:string,exerciseId:string,reps:int|string|null,weightKg:?string}
 */
final class WorkoutInProgressRepository implements WorkoutInProgressRepositoryInterface {
    private const DATE = 'Y-m-d H:i:s';

    public function __construct(private readonly PDO $pdo){}

    public function findByOwner(OwnerId $ownerId):?WorkoutInProgress {
        $stmt = $this->pdo->prepare(
            "SELECT workoutId, ownerId, routineId, startedAt, version FROM training_workouts_in_progress WHERE ownerId = :ownerId"
        );
        $stmt->execute(["ownerId"=>$ownerId->value()]);
        /** @var InProgressRow|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) return null;

        // Sin ORDER BY: la entidad ordena sus casillas al construirse.
        $sets = $this->pdo->prepare(
            "SELECT position, setIndex, side, exerciseId, reps, weightKg FROM training_workout_in_progress_sets WHERE workoutId = :workoutId"
        );
        $sets->execute(["workoutId"=>$row['workoutId']]);
        /** @var list<SetRow> $setRows */
        $setRows = $sets->fetchAll(PDO::FETCH_ASSOC);

        return self::reconstitute($row, $setRows);
    }

    /**
     * Las dos claves únicas pueden saltar, y cada una es una salida distinta: el índice del dueño es un conflicto (otra
     * petición creó la suya a la vez) y la clave primaria, un id que ya usa la sesión en curso de otro usuario (el id lo
     * elige el cliente). Sin encadenar la de PDO: su mensaje copia el valor. Con otra clave, el error sigue tal cual.
     */
    public function add(WorkoutInProgress $workout):void {
        try {
            $this->pdo->prepare(
                "INSERT INTO training_workouts_in_progress (workoutId, ownerId, routineId, startedAt, version)
                 VALUES (:workoutId, :ownerId, :routineId, :startedAt, :version)"
            )->execute([
                "workoutId"=>$workout->id()->value(),
                "ownerId"=>$workout->ownerId()->value(),
                "routineId"=>$workout->routineId()->value(),
                "startedAt"=>$workout->startedAt()->value()->format(self::DATE),
                "version"=>$workout->version(),
            ]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) throw $e;
            if (str_contains($e->getMessage(), 'UQK_training_workouts_in_progress_owner')) {
                throw new WorkoutInProgressConflictException("El usuario ya tiene una sesión en curso: otra petición la creó a la vez (índice UQK_training_workouts_in_progress_owner)");
            }
            if (str_contains($e->getMessage(), "'training_workouts_in_progress.PRIMARY'")) {
                throw new InvalidInputException("El id de la sesión en curso ya lo usa la de otro usuario (clave primaria)");
            }
            throw $e;
        }
        $this->insertSets($workout);
    }

    /**
     * Un solo UPDATE con la versión esperada en el WHERE: InnoDB bloquea la fila, así que de dos peticiones a la vez
     * la segunda espera y después ya no la encuentra en esa versión. MySQL cuenta las filas que cambian, no las que
     * encuentra: por eso la versión nueva tiene que ser distinta de la esperada (replaceMarks() la sube).
     */
    public function update(WorkoutInProgress $workout, int $expectedVersion):bool {
        if ($workout->version() === $expectedVersion) {
            throw new \LogicException("La versión nueva tiene que ser distinta de la esperada: falta replaceMarks()");
        }
        $stmt = $this->pdo->prepare(
            "UPDATE training_workouts_in_progress SET version = :version
             WHERE workoutId = :workoutId AND ownerId = :ownerId AND version = :expected"
        );
        $stmt->execute([
            "version"=>$workout->version(),
            "workoutId"=>$workout->id()->value(),
            "ownerId"=>$workout->ownerId()->value(),
            "expected"=>$expectedVersion,
        ]);
        if ($stmt->rowCount() !== 1) return false;

        $this->pdo->prepare("DELETE FROM training_workout_in_progress_sets WHERE workoutId = :workoutId")
            ->execute(["workoutId"=>$workout->id()->value()]);
        $this->insertSets($workout);
        return true;
    }

    /** Las casillas se van con ella (ON DELETE CASCADE). */
    public function delete(WorkoutInProgress $workout):void {
        $this->pdo->prepare("DELETE FROM training_workouts_in_progress WHERE workoutId = :workoutId AND ownerId = :ownerId")
            ->execute(["workoutId"=>$workout->id()->value(), "ownerId"=>$workout->ownerId()->value()]);
    }

    private function insertSets(WorkoutInProgress $workout):void {
        $insert = $this->pdo->prepare(
            "INSERT INTO training_workout_in_progress_sets (workoutId, position, setIndex, side, exerciseId, reps, weightKg)
             VALUES (:workoutId, :position, :setIndex, :side, :exerciseId, :reps, :weightKg)"
        );
        foreach ($workout->marked() as $mark) {
            $set = $mark->set();
            $insert->execute([
                "workoutId"=>$workout->id()->value(),
                "position"=>$mark->entry(),
                "setIndex"=>$set->setIndex(),
                "side"=>$set->side()->value,
                "exerciseId"=>$mark->exerciseId()->value(),
                "reps"=>$set->reps()?->value(),
                "weightKg"=>self::decimal($set->weight()),
            ]);
        }
    }

    /** Las centésimas, escritas como DECIMAL(6,2): sin pasar por la coma flotante. */
    private static function decimal(?Weight $weight):?string {
        return $weight === null ? null : sprintf('%d.%02d', intdiv($weight->hundredths(), 100), $weight->hundredths() % 100);
    }

    /**
     * @param InProgressRow $row
     * @param list<SetRow> $setRows
     * @throws CorruptedPersistedDataException si una fila no cumple las reglas
     */
    private static function reconstitute(array $row, array $setRows):WorkoutInProgress {
        $version = (int) $row['version'];
        if ($version < WorkoutInProgress::FIRST_VERSION) {
            throw new CorruptedPersistedDataException("Una sesión en curso guardada tiene una versión menor que " . WorkoutInProgress::FIRST_VERSION);
        }
        $marked = array_map(static fn(array $set) => new MarkedSet(
            (int) $set['position'],
            ExerciseId::fromString($set['exerciseId']),
            new CompletedSet(
                (int) $set['setIndex'],
                Side::fromString($set['side']),
                $set['reps'] === null ? null : RepCount::fromStored((int) $set['reps']),
                $set['weightKg'] === null ? null : Weight::fromStored($set['weightKg']),
            ),
        ), $setRows);

        return WorkoutInProgress::reconstitute(
            WorkoutId::fromString($row['workoutId']),
            OwnerId::fromString($row['ownerId']),
            RoutineId::fromString($row['routineId']),
            WorkoutStart::fromStored($row['startedAt']),
            $marked,
            $version,
        );
    }
}
