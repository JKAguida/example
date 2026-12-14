<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\DiscardWorkoutInProgressRequestDTO;
use App\Training\Application\UseCase\DiscardWorkoutInProgress;

/** POST /training/workouts/in-progress/discard con el `id` de la sesión en curso. Idempotente. */
final class DiscardWorkoutInProgressController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly DiscardWorkoutInProgress $discardWorkoutInProgress,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['id']);

        $this->discardWorkoutInProgress->execute(new DiscardWorkoutInProgressRequestDTO($this->req->userId(), $data['id']));
        $response = new Response(msg: "Sesión en curso descartada.");
        $response->send();
    }
}
