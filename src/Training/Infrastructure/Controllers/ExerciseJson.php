<?php

namespace App\Training\Infrastructure\Controllers;
use App\Training\Application\DTO\ExerciseResponseDTO;

/** La forma JSON de un ejercicio, la misma en el listado, el alta y el cambio. */
final class ExerciseJson {
    private function __construct(){}

    /** @return array{id:string,name:string,notes:?string,videoUrl:?string,unilateral:bool} */
    public static function of(ExerciseResponseDTO $exercise):array {
        return [
            "id"=>$exercise->id(),
            "name"=>$exercise->name(),
            "notes"=>$exercise->notes(),
            "videoUrl"=>$exercise->videoUrl(),
            "unilateral"=>$exercise->unilateral(),
        ];
    }
}
