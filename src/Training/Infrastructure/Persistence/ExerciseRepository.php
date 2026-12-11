<?php

namespace App\Training\Infrastructure\Persistence;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Training\Domain\Exception\ExerciseInUseException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use PDO;
use PDOException;

final class ExerciseRepository implements ExerciseRepositoryInterface {
    private const COLUMNS = "exerciseId, ownerId, name, notes, videoUrl, unilateral";

    public function __construct(private readonly PDO $pdo){}

    public function findByIdAndOwner(ExerciseId $id, OwnerId $ownerId):?Exercise {
        $stmt = $this->pdo->prepare(
            "SELECT " . self::COLUMNS . " FROM training_exercises WHERE exerciseId = :exerciseId AND ownerId = :ownerId LIMIT 1"
        );
        $stmt->execute(["exerciseId"=>$id->value(), "ownerId"=>$ownerId->value()]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? self::reconstitute($row) : null;
    }

    public function findAllByOwner(OwnerId $ownerId):array {
        // El orden lo da la collation del nombre (sin distinguir mayúsculas); el id desempata.
        $stmt = $this->pdo->prepare(
            "SELECT " . self::COLUMNS . " FROM training_exercises WHERE ownerId = :ownerId ORDER BY name, exerciseId"
        );
        $stmt->execute(["ownerId"=>$ownerId->value()]);

        $exercises = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $exercises[] = self::reconstitute($row);
        }
        return $exercises;
    }

    public function findByIdsAndOwner(array $ids, OwnerId $ownerId):array {
        if ($ids === []) return [];
        $placeholders = [];
        $params = ["ownerId"=>$ownerId->value()];
        foreach ($ids as $i => $id) {
            $placeholders[] = ":id$i";
            $params["id$i"] = $id->value();
        }
        $stmt = $this->pdo->prepare(
            "SELECT " . self::COLUMNS . " FROM training_exercises WHERE ownerId = :ownerId AND exerciseId IN (" . implode(', ', $placeholders) . ")"
        );
        $stmt->execute($params);

        $exercises = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $exercises[] = self::reconstitute($row);
        }
        return $exercises;
    }

    public function save(Exercise $exercise):void {
        $data = [
            "exerciseId"=>$exercise->id()->value(),
            "name"=>$exercise->name()->value(),
            "notes"=>$exercise->notes()?->value(),
            "videoUrl"=>$exercise->videoUrl()?->value(),
            "unilateral"=>$exercise->isUnilateral() ? 1 : 0,
        ];
        // Crear o actualizar lo decide el id, como en UserRepository: un INSERT … ON DUPLICATE KEY UPDATE
        // también saltaría con el índice del nombre y reescribiría otro ejercicio. El dueño no se actualiza nunca.
        if ($this->exists($exercise->id())) {
            $sql = "UPDATE training_exercises SET name = :name, notes = :notes, videoUrl = :videoUrl, unilateral = :unilateral WHERE exerciseId = :exerciseId";
        } else {
            $data["ownerId"] = $exercise->ownerId()->value();
            $sql = "INSERT INTO training_exercises (exerciseId, ownerId, name, notes, videoUrl, unilateral)
                    VALUES (:exerciseId, :ownerId, :name, :notes, :videoUrl, :unilateral)";
        }

        try {
            $this->pdo->prepare($sql)->execute($data);
        } catch (PDOException $e) {
            if (!self::isTakenName($e)) throw $e;
            // No se encadena la de PDO: su mensaje copia el nombre, que lo escribió el usuario, y llegaría al log.
            throw new ExerciseNameAlreadyExistsException(
                "Ya hay un ejercicio del usuario con ese nombre (índice UQK_training_exercises_owner_name)"
            );
        }
    }

    public function delete(Exercise $exercise):void {
        // También por dueño: defensa en profundidad, aunque el caso de uso solo borra lo que cargó "de este dueño".
        $stmt = $this->pdo->prepare("DELETE FROM training_exercises WHERE exerciseId = :exerciseId AND ownerId = :ownerId");
        try {
            $stmt->execute(["exerciseId"=>$exercise->id()->value(), "ownerId"=>$exercise->ownerId()->value()]);
        } catch (PDOException $e) {
            // 1451: una entrada de rutina lo usa (ON DELETE RESTRICT). Quien borra lo mira antes; esto solo pasa si
            // una rutina lo añadió entre medias, y entonces no hay nombres que dar.
            if (!(($e->errorInfo[1] ?? null) === 1451 && str_contains($e->getMessage(), 'FK_training_routine_entries_exercises'))) throw $e;
            throw new ExerciseInUseException([], "Una entrada de rutina usa el ejercicio (clave foránea FK_training_routine_entries_exercises)");
        }
    }

    /** Error 1062 (clave repetida) en el índice único (dueño, nombre). Con otra clave, el error sigue tal cual. */
    private static function isTakenName(PDOException $e):bool {
        return ($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'UQK_training_exercises_owner_name');
    }

    private function exists(ExerciseId $id):bool {
        $stmt = $this->pdo->prepare("SELECT 1 FROM training_exercises WHERE exerciseId = :exerciseId LIMIT 1");
        $stmt->execute(["exerciseId"=>$id->value()]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array{exerciseId:string,ownerId:string,name:string,notes:?string,videoUrl:?string,unilateral:int|string} $row
     * @throws CorruptedPersistedDataException si la fila no cumple las reglas
     */
    private static function reconstitute(array $row):Exercise {
        return Exercise::reconstitute(
            ExerciseId::fromString($row['exerciseId']),
            OwnerId::fromString($row['ownerId']),
            ExerciseName::fromString($row['name']),
            $row['notes'] === null ? null : ExerciseNotes::fromString($row['notes']),
            $row['videoUrl'] === null ? null : VideoUrl::fromString($row['videoUrl']),
            self::unilateral($row['unilateral']),
        );
    }

    /**
     * TINYINT(1) admite cualquier número de -128 a 127: solo 0 y 1 tienen sentido. Llega como texto o como
     * entero según cómo prepare PDO las consultas.
     *
     * @throws CorruptedPersistedDataException con otro valor
     */
    private static function unilateral(int|string $stored):bool {
        return match ((string) $stored) {
            '0' => false,
            '1' => true,
            default => throw new CorruptedPersistedDataException("Un ejercicio guardado tiene en unilateral un valor que no es 0 ni 1"),
        };
    }
}
