<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\UseCase\GetWorkoutInProgress;

final class GetWorkoutInProgressController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly GetWorkoutInProgress $getWorkoutInProgress,
        private readonly Request $req
    ){}

    public function execute(): void {
        // El dueño es el usuario del access token, que puso ahí CheckAuthMiddleware.
        $workout = $this->getWorkoutInProgress->execute($this->req->userId());
        $response = new Response(
            msg: $workout === null ? "No tienes ninguna sesión en curso." : "Se ha recuperado la sesión en curso.",
            data: ["inProgress"=>$workout === null ? null : WorkoutInProgressJson::of($workout)]
        );
        $response->send();
    }
}
