<?php

namespace App\Training\Infrastructure\Persistence;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use PDO;

/**
 * Las sesiones en training_workouts. Las fechas van como texto sin zona ("Y-m-d H:i:s"): la conexión está en UTC
 * (MySqlConnection), así que se guarda el instante que dice la app.
 *
 * @phpstan-type WorkoutRow array{workoutId:string,ownerId:string,routineId:?string,routineName:string,startedAt:string,endedAt:string}
 */
final class WorkoutRepository implements WorkoutRepositoryInterface {
    private const DATE = 'Y-m-d H:i:s';

    public function __construct(private readonly PDO $pdo){}

    /** Solo inserta: una sesión guardada no cambia, y la clave primaria rechaza un id repetido. */
    public function save(Workout $workout):void {
        $period = $workout->period();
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

    public function latestByOwner(OwnerId $ownerId, int $limit):array {
        // El índice (ownerId, startedAt) sirve para el filtro y el orden. A igual inicio, el id mayor primero:
        // con UUIDv7, el que se guardó después.
        $stmt = $this->pdo->prepare(
            "SELECT workoutId, ownerId, routineId, routineName, startedAt, endedAt FROM training_workouts
             WHERE ownerId = :ownerId ORDER BY startedAt DESC, workoutId DESC LIMIT :limit"
        );
        $stmt->bindValue("ownerId", $ownerId->value());
        $stmt->bindValue("limit", $limit, PDO::PARAM_INT);
        $stmt->execute();
        /** @var list<WorkoutRow> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(self::reconstitute(...), $rows);
    }

    /**
     * @param WorkoutRow $row
     * @throws \App\Shared\Domain\Exception\CorruptedPersistedDataException si la fila no cumple las reglas
     */
    private static function reconstitute(array $row):Workout {
        return Workout::reconstitute(
            WorkoutId::fromString($row['workoutId']),
            OwnerId::fromString($row['ownerId']),
            $row['routineId'] === null ? null : RoutineId::fromString($row['routineId']),
            RoutineName::fromString($row['routineName']),
            WorkoutPeriod::fromStored($row['startedAt'], $row['endedAt']),
        );
    }
}
