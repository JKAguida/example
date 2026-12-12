<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\ExerciseProgressPointResponseDTO;
use App\Training\Application\DTO\ExerciseProgressResponseDTO;
use App\Training\Application\UseCase\GetExerciseProgress;

/**
 * GET /training/exercise-progress: el progreso por ejercicio, con todo el historial (sin query). Los kilos salen como
 * número JSON: json_encode escribe 15.0 como 15.
 *
 * @phpstan-type SessionJson array{workoutId:string,startedAt:string,setsDone:int,totalReps:int,maxWeightKg:?float,volumeKg:?float}
 */
final class GetExerciseProgressController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly GetExerciseProgress $getExerciseProgress,
        private readonly Request $req
    ){}

    public function execute(): void {
        // El dueño es el usuario del access token, que puso ahí CheckAuthMiddleware.
        $exercises = $this->getExerciseProgress->execute($this->req->userId());
        $response = new Response(
            msg: "Se ha calculado el progreso.",
            data: ["exercises"=>array_map(self::exercise(...), $exercises)]
        );
        $response->send();
    }

    /** @return array{exerciseId:?string,name:string,unilateral:bool,sessions:list<SessionJson>} */
    private static function exercise(ExerciseProgressResponseDTO $exercise):array {
        return [
            "exerciseId"=>$exercise->exerciseId(),
            "name"=>$exercise->name(),
            "unilateral"=>$exercise->unilateral(),
            "sessions"=>array_map(
                static fn(ExerciseProgressPointResponseDTO $point) => [
                    "workoutId"=>$point->workoutId(),
                    "startedAt"=>$point->startedAt(),
                    "setsDone"=>$point->setsDone(),
                    "totalReps"=>$point->totalReps(),
                    "maxWeightKg"=>$point->maxWeightKg(),
                    "volumeKg"=>$point->volumeKg(),
                ],
                $exercise->sessions(),
            ),
        ];
    }
}
