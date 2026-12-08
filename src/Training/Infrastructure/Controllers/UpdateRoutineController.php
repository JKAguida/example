<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\UpdateRoutineRequestDTO;
use App\Training\Application\UseCase\UpdateRoutine;

final class UpdateRoutineController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly UpdateRoutine $updateRoutine,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['id','name']);
        PayloadValidator::validateList($data,['entries']);

        // Se manda la rutina entera: la lista recibida sustituye a la guardada.
        $routine = $this->updateRoutine->execute(new UpdateRoutineRequestDTO(
            $this->req->userId(),
            $data['id'],
            $data['name'],
            RoutineEntriesJson::read($data['entries']),
        ));
        $response = new Response(
            msg: "Rutina actualizada.",
            data: ["routine"=>RoutineJson::of($routine)]
        );
        $response->send();
    }
}
