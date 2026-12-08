<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\DeleteExerciseRequestDTO;
use App\Training\Application\UseCase\DeleteExercise;

final class DeleteExerciseController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly DeleteExercise $deleteExercise,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['id']);

        $this->deleteExercise->execute(new DeleteExerciseRequestDTO($this->req->userId(), $data['id']));
        $response = new Response(msg: "Ejercicio eliminado.");
        $response->send();
    }
}
