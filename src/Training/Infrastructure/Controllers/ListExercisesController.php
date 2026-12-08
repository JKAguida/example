<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\UseCase\ListExercises;

final class ListExercisesController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly ListExercises $listExercises,
        private readonly Request $req
    ){}

    public function execute(): void {
        // El dueño es el usuario del access token, que puso ahí CheckAuthMiddleware.
        $exercises = $this->listExercises->execute($this->req->userId());
        $response = new Response(
            msg: "Se han recuperado los ejercicios.",
            data: ["exercises"=>array_map(static fn($exercise) => ExerciseJson::of($exercise), $exercises)]
        );
        $response->send();
    }
}
