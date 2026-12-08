<?php

namespace App\Training\Infrastructure\Controllers;
use App\Training\Application\DTO\RoutineEntryResponseDTO;
use App\Training\Application\DTO\RoutineResponseDTO;

/**
 * La forma JSON de una rutina, la misma en el listado, el alta y el cambio. Cada entrada lleva el ejercicio
 * (id, nombre y enlace) para pintarla sin pedir los ejercicios aparte.
 *
 * @phpstan-type EntryJson array{exercise:array{id:string,name:string,videoUrl:?string},sets:int,repsMin:int,repsMax:int,weightKg:?float}
 */
final class RoutineJson {
    private function __construct(){}

    /** @return array{id:string,name:string,entries:list<EntryJson>} */
    public static function of(RoutineResponseDTO $routine):array {
        return [
            "id"=>$routine->id(),
            "name"=>$routine->name(),
            "entries"=>array_map(static fn(RoutineEntryResponseDTO $e) => [
                "exercise"=>["id"=>$e->exerciseId(), "name"=>$e->exerciseName(), "videoUrl"=>$e->exerciseVideoUrl()],
                "sets"=>$e->sets(),
                "repsMin"=>$e->repsMin(),
                "repsMax"=>$e->repsMax(),
                "weightKg"=>$e->weightKg(),
            ], $routine->entries()),
        ];
    }
}
