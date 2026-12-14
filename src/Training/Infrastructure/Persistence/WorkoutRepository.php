<?php

namespace App\Training\Infrastructure\Persistence;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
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
use PDO;
use PDOException;

/**
 * Las sesiones en training_workouts, sus entradas en training_workout_entries y las series hechas en
 * training_workout_sets. Las fechas van como texto sin zona ("Y-m-d H:i:s"): la conexión está en UTC
 * (MySqlConnection), así que se guarda el instante que dice la app.
 *
 * Con las emulated prepares de PDO los números llegan como texto ("3"), y DECIMAL siempre ("22.50").
 *
 * @phpstan-type WorkoutRow array{workoutId:string,ownerId:string,routineId:?string,routineName:string,startedAt:string,endedAt:string}
 * @phpstan-type EntryRow array{workoutId:string,position:int|string,exerciseId:?string,exerciseName:string,unilateral:int|string,sets:int|string,repsMin:int|string,repsMax:int|string,weightKg:?string}
 * @phpstan-type SetRow array{workoutId:string,position:int|string,setIndex:int|string,side:string,reps:int|string|null,weightKg:?string}
 */
final class WorkoutRepository implements WorkoutRepositoryInterface {
    private const DATE = 'Y-m-d H:i:s';

    public function __construct(private readonly PDO $pdo){}

    /**
     * Solo inserta: una sesión guardada no cambia, y la clave primaria rechaza un id repetido (antes de escribir
     * ninguna entrada), que sale como InvalidInputException. Va dentro de la transacción de quien llama: si falla a
     * medias, se deshace entera.
     */
    public function save(Workout $workout):void {
        $period = $workout->period();
        try {
            $this->insertWorkout($workout, $period);
        } catch (PDOException $e) {
            // El id lo genera el navegador: repetido (una sesión ya guardada, de este dueño o de otro) es un error del
            // cliente. Sin encadenar la de PDO: su mensaje copia el id. Con otra clave, el error sigue tal cual.
            if (!(($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), "'training_workouts.PRIMARY'"))) throw $e;
            throw new InvalidInputException("Ya hay una sesión guardada con ese id (clave primaria de training_workouts)");
        }

        $insertEntry = $this->pdo->prepare(
            "INSERT INTO training_workout_entries (workoutId, position, exerciseId, exerciseName, unilateral, sets, repsMin, repsMax, weightKg)
             VALUES (:workoutId, :position, :exerciseId, :exerciseName, :unilateral, :sets, :repsMin, :repsMax, :weightKg)"
        );
        $insertSet = $this->pdo->prepare(
            "INSERT INTO training_workout_sets (workoutId, position, setIndex, side, reps, weightKg)
             VALUES (:workoutId, :position, :setIndex, :side, :reps, :weightKg)"
        );
        foreach ($workout->entries() as $position => $entry) {
            $weight = $entry->weight();
            $insertEntry->execute([
                "workoutId"=>$workout->id()->value(),
                "position"=>$position,
                "exerciseId"=>$entry->exerciseId()?->value(),
                "exerciseName"=>$entry->exerciseName()->value(),
                "unilateral"=>$entry->isUnilateral() ? 1 : 0,
                "sets"=>$entry->sets()->value(),
                "repsMin"=>$entry->reps()->min(),
                "repsMax"=>$entry->reps()->max(),
                "weightKg"=>self::decimal($weight),
            ]);
            foreach ($entry->completedSets() as $set) {
                $insertSet->execute([
                    "workoutId"=>$workout->id()->value(),
                    "position"=>$position,
                    "setIndex"=>$set->setIndex(),
                    "side"=>$set->side()->value,
                    "reps"=>$set->reps()?->value(),
                    "weightKg"=>self::decimal($set->weight()),
                ]);
            }
        }
    }

    private function insertWorkout(Workout $workout, WorkoutPeriod $period):void {
        $this->pdo->prepare(
            "INSERT INTO training_workouts (workoutId, ownerId, routineId, routineName, startedAt, endedAt)
             VALUES (:workoutId, :ownerId, :routineId, :routineName, :startedAt, :endedAt)"
        )->execute([
            "workoutId"=>$workout->id()->value(),
            "ownerId"=>$workout->ownerId()->value(),
            "routineId"=>$workout->routineId()?->value(),
            "routineName"=>$workout->routineName()->value(),
            "startedAt"=>$period->startedAt()->format(self::DATE),
            "endedAt"=>$period->endedAt()->format(self::DATE),
        ]);
    }

    public function findByIdAndOwner(WorkoutId $id, OwnerId $ownerId):?Workout {
        $stmt = $this->pdo->prepare(
            "SELECT workoutId, ownerId, routineId, routineName, startedAt, endedAt FROM training_workouts
             WHERE workoutId = :workoutId AND ownerId = :ownerId"
        );
        $stmt->execute(["workoutId"=>$id->value(), "ownerId"=>$ownerId->value()]);
        /** @var list<WorkoutRow> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $this->withEntries($rows)[0] ?? null;
    }

    public function latestByOwner(OwnerId $ownerId, int $limit):array {
        return $this->byOwner($ownerId, $limit);
    }

    public function allByOwner(OwnerId $ownerId):array {
        return $this->byOwner($ownerId, null);
    }

    /**
     * @param ?positive-int $limit null para todas
     * @return list<Workout>
     */
    private function byOwner(OwnerId $ownerId, ?int $limit):array {
        // El índice (ownerId, startedAt) sirve para el filtro y el orden. A igual inicio, el id mayor primero:
        // con UUIDv7, el que se guardó después.
        $stmt = $this->pdo->prepare(
            "SELECT workoutId, ownerId, routineId, routineName, startedAt, endedAt FROM training_workouts
             WHERE ownerId = :ownerId ORDER BY startedAt DESC, workoutId DESC" . ($limit === null ? "" : " LIMIT :limit")
        );
        $stmt->bindValue("ownerId", $ownerId->value());
        if ($limit !== null) $stmt->bindValue("limit", $limit, PDO::PARAM_INT);
        $stmt->execute();
        /** @var list<WorkoutRow> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $this->withEntries($rows);
    }

    /**
     * Las sesiones de esas filas, en el mismo orden, con sus entradas y series.
     *
     * @param list<WorkoutRow> $rows
     * @return list<Workout>
     */
    private function withEntries(array $rows):array {
        if ($rows === []) return [];

        // Dos consultas más para todas las sesiones a la vez, no dos por sesión.
        $ids = array_column($rows, 'workoutId');
        $in = implode(', ', array_fill(0, count($ids), '?'));
        /** @var list<EntryRow> $entryRows */
        $entryRows = $this->select(
            "SELECT workoutId, position, exerciseId, exerciseName, unilateral, sets, repsMin, repsMax, weightKg
             FROM training_workout_entries WHERE workoutId IN ($in) ORDER BY workoutId, position", $ids
        );
        /** @var list<SetRow> $setRows */
        $setRows = $this->select(
            "SELECT workoutId, position, setIndex, side, reps, weightKg FROM training_workout_sets WHERE workoutId IN ($in)", $ids
        );

        $setsByEntry = [];
        foreach ($setRows as $set) {
            $setsByEntry[$set['workoutId'] . '#' . $set['position']][] = new CompletedSet(
                (int) $set['setIndex'],
                Side::fromString($set['side']),
                $set['reps'] === null ? null : RepCount::fromStored((int) $set['reps']),
                $set['weightKg'] === null ? null : Weight::fromStored($set['weightKg']),
            );
        }
        $entriesByWorkout = [];
        foreach ($entryRows as $entry) {
            $entriesByWorkout[$entry['workoutId']][] = self::entry($entry, $setsByEntry[$entry['workoutId'] . '#' . $entry['position']] ?? []);
        }

        return array_map(fn(array $row) => self::reconstitute($row, $entriesByWorkout[$row['workoutId']] ?? []), $rows);
    }

    /** Las centésimas, escritas como DECIMAL(6,2): sin pasar por la coma flotante. */
    private static function decimal(?Weight $weight):?string {
        return $weight === null ? null : sprintf('%d.%02d', intdiv($weight->hundredths(), 100), $weight->hundredths() % 100);
    }

    /**
     * @param list<string> $params
     * @return list<array<string, mixed>>
     */
    private function select(string $sql, array $params):array {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        /** @var list<array<string, mixed>> */
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param EntryRow $row
     * @param list<CompletedSet> $sets
     * @throws CorruptedPersistedDataException si la fila no cumple las reglas
     */
    private static function entry(array $row, array $sets):WorkoutEntry {
        $unilateral = match ((string) $row['unilateral']) {
            '0' => false,
            '1' => true,
            default => throw new CorruptedPersistedDataException("Una entrada de sesión guardada tiene en unilateral un valor que no es 0 ni 1"),
        };
        return WorkoutEntry::fromStored(
            $row['exerciseId'] === null ? null : ExerciseId::fromString($row['exerciseId']),
            ExerciseName::fromString($row['exerciseName']),
            $unilateral,
            Sets::fromStored((int) $row['sets']),
            RepRange::fromStored((int) $row['repsMin'], (int) $row['repsMax']),
            $row['weightKg'] === null ? null : Weight::fromStored($row['weightKg']),
            $sets,
        );
    }

    /**
     * @param WorkoutRow $row
     * @param list<WorkoutEntry> $entries
     * @throws CorruptedPersistedDataException si la fila no cumple las reglas
     */
    private static function reconstitute(array $row, array $entries):Workout {
        return Workout::reconstitute(
            WorkoutId::fromString($row['workoutId']),
            OwnerId::fromString($row['ownerId']),
            $row['routineId'] === null ? null : RoutineId::fromString($row['routineId']),
            RoutineName::fromString($row['routineName']),
            WorkoutPeriod::fromStored($row['startedAt'], $row['endedAt']),
            $entries,
        );
    }
}
