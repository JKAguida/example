<?php

namespace App\Training\Infrastructure\Controllers;
use App\Training\Application\DTO\WorkoutResponseDTO;

/** La forma JSON de una sesión, la misma en el alta y en el listado. Fechas en ISO 8601 UTC. */
final class WorkoutJson {
    private function __construct(){}

    /** @return array{id:string,routineId:?string,routineName:string,startedAt:string,endedAt:string,durationSeconds:int} */
    public static function of(WorkoutResponseDTO $workout):array {
        return [
            "id"=>$workout->id(),
            "routineId"=>$workout->routineId(),
            "routineName"=>$workout->routineName(),
            "startedAt"=>$workout->startedAt(),
            "endedAt"=>$workout->endedAt(),
            "durationSeconds"=>$workout->durationSeconds(),
        ];
    }
}
