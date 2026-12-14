<?php

namespace App\Training\Infrastructure\Controllers;
use App\Training\Application\DTO\MarkedSetResponseDTO;
use App\Training\Application\DTO\WorkoutInProgressResponseDTO;

/**
 * La forma JSON de la sesión en curso. Las casillas tienen la misma forma que manda el navegador en `completedSets`
 * (posiciones desde 0, el lado "left", "right" o null), para que otro dispositivo las pinte tal cual. Inicio en ISO
 * 8601 UTC.
 *
 * @phpstan-type MarkedSetJson array{entry:int,set:int,side:?string,exerciseId:string,reps:?int,weightKg:?float}
 */
final class WorkoutInProgressJson {
    private function __construct(){}

    /** @return array{id:string,routineId:string,routineName:string,startedAt:string,version:int,completedSets:list<MarkedSetJson>} */
    public static function of(WorkoutInProgressResponseDTO $workout):array {
        return [
            "id"=>$workout->id(),
            "routineId"=>$workout->routineId(),
            "routineName"=>$workout->routineName(),
            "startedAt"=>$workout->startedAt(),
            "version"=>$workout->version(),
            "completedSets"=>array_map(static fn(MarkedSetResponseDTO $set) => [
                "entry"=>$set->entry(),
                "set"=>$set->set(),
                "side"=>$set->side(),
                "exerciseId"=>$set->exerciseId(),
                "reps"=>$set->reps(),
                "weightKg"=>$set->weightKg(),
            ], $workout->completedSets()),
        ];
    }
}
