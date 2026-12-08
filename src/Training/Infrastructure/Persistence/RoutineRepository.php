<?php

namespace App\Training\Infrastructure\Persistence;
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
use PDO;
use PDOException;

/**
 * @phpstan-type RoutineRow array{routineId:string,ownerId:string,name:string}
 * @phpstan-type EntryRow array{routineId:string,exerciseId:string,sets:int|string,repsMin:int|string,repsMax:int|string,weightKg:?string}
 */
final class RoutineRepository implements RoutineRepositoryInterface {
    private const ENTRY_COLUMNS = "e.routineId, e.exerciseId, e.sets, e.repsMin, e.repsMax, e.weightKg";

    public function __construct(private readonly PDO $pdo){}

    public function findByIdAndOwner(RoutineId $id, OwnerId $ownerId):?Routine {
        $stmt = $this->pdo->prepare(
            "SELECT routineId, ownerId, name FROM training_routines WHERE routineId = :routineId AND ownerId = :ownerId LIMIT 1"
        );
        $stmt->execute(["routineId"=>$id->value(), "ownerId"=>$ownerId->value()]);
        /** @var RoutineRow|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;

        $entries = $this->pdo->prepare(
            "SELECT " . self::ENTRY_COLUMNS . " FROM training_routine_entries e WHERE e.routineId = :routineId ORDER BY e.position"
        );
        $entries->execute(["routineId"=>$id->value()]);
        /** @var list<EntryRow> $entryRows */
        $entryRows = $entries->fetchAll(PDO::FETCH_ASSOC);

        return self::reconstitute($row, $entryRows);
    }

    public function findAllByOwner(OwnerId $ownerId):array {
        $stmt = $this->pdo->prepare(
            "SELECT routineId, ownerId, name FROM training_routines WHERE ownerId = :ownerId ORDER BY name, routineId"
        );
        $stmt->execute(["ownerId"=>$ownerId->value()]);
        /** @var list<RoutineRow> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Todas las entradas del dueño en una consulta, agrupadas después por rutina.
        $entries = $this->pdo->prepare(
            "SELECT " . self::ENTRY_COLUMNS . " FROM training_routine_entries e
             JOIN training_routines r ON r.routineId = e.routineId
             WHERE r.ownerId = :ownerId ORDER BY e.routineId, e.position"
        );
        $entries->execute(["ownerId"=>$ownerId->value()]);
        $byRoutine = [];
        /** @var EntryRow $entry */
        foreach ($entries->fetchAll(PDO::FETCH_ASSOC) as $entry) {
            $byRoutine[$entry['routineId']][] = $entry;
        }

        return array_map(static fn(array $row) => self::reconstitute($row, $byRoutine[$row['routineId']] ?? []), $rows);
    }

    public function save(Routine $routine):void {
        $routineId = $routine->id()->value();
        // Como en los ejercicios, crear o actualizar lo decide el id; el dueño de una rutina guardada no cambia.
        if ($this->exists($routine->id())) {
            $this->writeName("UPDATE training_routines SET name = :name WHERE routineId = :routineId", [
                "routineId"=>$routineId, "name"=>$routine->name()->value(),
            ]);
            $this->pdo->prepare("DELETE FROM training_routine_entries WHERE routineId = :routineId")->execute(["routineId"=>$routineId]);
        } else {
            $this->writeName("INSERT INTO training_routines (routineId, ownerId, name) VALUES (:routineId, :ownerId, :name)", [
                "routineId"=>$routineId, "ownerId"=>$routine->ownerId()->value(), "name"=>$routine->name()->value(),
            ]);
        }

        $insert = $this->pdo->prepare(
            "INSERT INTO training_routine_entries (routineId, position, exerciseId, sets, repsMin, repsMax, weightKg)
             VALUES (:routineId, :position, :exerciseId, :sets, :repsMin, :repsMax, :weightKg)"
        );
        foreach ($routine->entries()->all() as $position => $entry) {
            $weight = $entry->weight();
            $insert->execute([
                "routineId"=>$routineId,
                "position"=>$position,
                "exerciseId"=>$entry->exerciseId()->value(),
                "sets"=>$entry->sets()->value(),
                "repsMin"=>$entry->reps()->min(),
                "repsMax"=>$entry->reps()->max(),
                // Texto con dos decimales, como lo devuelve MySQL: sin pasar por un float.
                "weightKg"=>$weight === null ? null : sprintf('%d.%02d', intdiv($weight->hundredths(), 100), $weight->hundredths() % 100),
            ]);
        }
    }

    public function delete(Routine $routine):void {
        // Las entradas se van por la cascada. También por dueño: defensa en profundidad.
        $stmt = $this->pdo->prepare("DELETE FROM training_routines WHERE routineId = :routineId AND ownerId = :ownerId");
        $stmt->execute(["routineId"=>$routine->id()->value(), "ownerId"=>$routine->ownerId()->value()]);
    }

    public function routineNamesUsing(ExerciseId $exerciseId, OwnerId $ownerId):array {
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT r.name, r.routineId FROM training_routines r
             JOIN training_routine_entries e ON e.routineId = r.routineId
             WHERE e.exerciseId = :exerciseId AND r.ownerId = :ownerId ORDER BY r.name, r.routineId"
        );
        $stmt->execute(["exerciseId"=>$exerciseId->value(), "ownerId"=>$ownerId->value()]);

        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    /** @param array<string,string> $params */
    private function writeName(string $sql, array $params):void {
        try {
            $this->pdo->prepare($sql)->execute($params);
        } catch (PDOException $e) {
            if (!(($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'UQK_training_routines_owner_name'))) throw $e;
            // No se encadena la de PDO: su mensaje copia el nombre, que lo escribió el usuario.
            throw new RoutineNameAlreadyExistsException(
                "Ya hay una rutina del usuario con ese nombre (índice UQK_training_routines_owner_name)"
            );
        }
    }

    private function exists(RoutineId $id):bool {
        $stmt = $this->pdo->prepare("SELECT 1 FROM training_routines WHERE routineId = :routineId LIMIT 1");
        $stmt->execute(["routineId"=>$id->value()]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param RoutineRow $row
     * @param list<EntryRow> $entryRows
     */
    private static function reconstitute(array $row, array $entryRows):Routine {
        return Routine::reconstitute(
            RoutineId::fromString($row['routineId']),
            OwnerId::fromString($row['ownerId']),
            RoutineName::fromString($row['name']),
            RoutineEntries::fromStored(array_map(static fn(array $e) => new RoutineEntry(
                ExerciseId::fromString($e['exerciseId']),
                Sets::fromStored((int) $e['sets']),
                RepRange::fromStored((int) $e['repsMin'], (int) $e['repsMax']),
                $e['weightKg'] === null ? null : Weight::fromStored($e['weightKg']),
            ), $entryRows)),
        );
    }
}
