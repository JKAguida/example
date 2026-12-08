<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\DeleteRoutineRequestDTO;
use App\Training\Application\UseCase\DeleteRoutine;

final class DeleteRoutineController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly DeleteRoutine $deleteRoutine,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['id']);

        $this->deleteRoutine->execute(new DeleteRoutineRequestDTO($this->req->userId(), $data['id']));
        $response = new Response(msg: "Rutina eliminada.");
        $response->send();
    }
}
