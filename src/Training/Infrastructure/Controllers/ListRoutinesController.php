<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\UseCase\ListRoutines;

final class ListRoutinesController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly ListRoutines $listRoutines,
        private readonly Request $req
    ){}

    public function execute(): void {
        // El dueño es el usuario del access token, que puso ahí CheckAuthMiddleware.
        $routines = $this->listRoutines->execute($this->req->userId());
        $response = new Response(
            msg: "Se han recuperado las rutinas.",
            data: ["routines"=>array_map(static fn($routine) => RoutineJson::of($routine), $routines)]
        );
        $response->send();
    }
}
