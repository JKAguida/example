<?php

namespace App\Training\Infrastructure\Controllers;
use App\Training\Application\DTO\CompletedSetResponseDTO;
use App\Training\Application\DTO\WorkoutEntryResponseDTO;
use App\Training\Application\DTO\WorkoutResponseDTO;

/**
 * La forma JSON de una sesión, la misma en el alta y en el listado. Fechas en ISO 8601 UTC. Cada entrada es la
 * copia de la rutina de ese día, con sus series hechas; posiciones de serie desde 0 y el lado como lo manda el
 * cliente ("left", "right" o null).
 *
 * @phpstan-type CompletedSetJson array{set:int,side:?string,reps:?int,weightKg:?float}
 * @phpstan-type EntryJson array{exerciseId:?string,exerciseName:string,unilateral:bool,sets:int,repsMin:int,repsMax:int,weightKg:?float,completedSets:list<CompletedSetJson>}
 */
final class WorkoutJson {
    private function __construct(){}

    /** @return array{id:string,routineId:?string,routineName:string,startedAt:string,endedAt:string,durationSeconds:int,entries:list<EntryJson>} */
    public static function of(WorkoutResponseDTO $workout):array {
        return [
            "id"=>$workout->id(),
            "routineId"=>$workout->routineId(),
            "routineName"=>$workout->routineName(),
            "startedAt"=>$workout->startedAt(),
            "endedAt"=>$workout->endedAt(),
            "durationSeconds"=>$workout->durationSeconds(),
            "entries"=>array_map(self::entry(...), $workout->entries()),
        ];
    }

    /** @return EntryJson */
    private static function entry(WorkoutEntryResponseDTO $entry):array {
        return [
            "exerciseId"=>$entry->exerciseId(),
            "exerciseName"=>$entry->exerciseName(),
            "unilateral"=>$entry->unilateral(),
            "sets"=>$entry->sets(),
            "repsMin"=>$entry->repsMin(),
            "repsMax"=>$entry->repsMax(),
            "weightKg"=>$entry->weightKg(),
            "completedSets"=>array_map(
                static fn(CompletedSetResponseDTO $set) => ["set"=>$set->set(), "side"=>$set->side(), "reps"=>$set->reps(), "weightKg"=>$set->weightKg()],
                $entry->completedSets(),
            ),
        ];
    }
}
