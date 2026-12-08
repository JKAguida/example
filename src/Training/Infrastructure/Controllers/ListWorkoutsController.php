<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\UseCase\ListWorkouts;

final class ListWorkoutsController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly ListWorkouts $listWorkouts,
        private readonly Request $req
    ){}

    public function execute(): void {
        // El dueño es el usuario del access token, que puso ahí CheckAuthMiddleware.
        $workouts = $this->listWorkouts->execute($this->req->userId());
        $response = new Response(
            msg: "Se han recuperado las sesiones.",
            data: ["workouts"=>array_map(WorkoutJson::of(...), $workouts)]
        );
        $response->send();
    }
}
