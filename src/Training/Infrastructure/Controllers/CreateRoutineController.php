<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\CreateRoutineRequestDTO;
use App\Training\Application\UseCase\CreateRoutine;

final class CreateRoutineController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly CreateRoutine $createRoutine,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['name']);
        PayloadValidator::validateList($data,['entries']);

        $routine = $this->createRoutine->execute(new CreateRoutineRequestDTO(
            $this->req->userId(),
            $data['name'],
            RoutineEntriesJson::read($data['entries']),
        ));
        $response = new Response(
            msg: "Rutina creada.",
            status_code: 201,
            data: ["routine"=>RoutineJson::of($routine)]
        );
        $response->send();
    }
}
