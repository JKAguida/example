<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\SaveWorkoutInProgressRequestDTO;
use App\Training\Application\UseCase\SaveWorkoutInProgress;

/**
 * POST /training/workouts/in-progress/save con `id`, `routineId` y `startedAt` (texto), `version` (entero, o null si el
 * dispositivo nunca la subió) y `completedSets` (todas las casillas marcadas, como al terminar).
 */
final class SaveWorkoutInProgressController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly SaveWorkoutInProgress $saveWorkoutInProgress,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['id','routineId','startedAt']);
        PayloadValidator::validateList($data,['completedSets']);

        $workout = $this->saveWorkoutInProgress->execute(new SaveWorkoutInProgressRequestDTO(
            $this->req->userId(),
            $data['id'],
            $data['routineId'],
            $data['startedAt'],
            WorkoutVersionJson::read($data),
            CompletedSetsJson::read($data['completedSets']),
        ));
        $response = new Response(
            msg: "Sesión en curso guardada.",
            data: ["inProgress"=>WorkoutInProgressJson::of($workout)]
        );
        $response->send();
    }
}
