<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\CreateExerciseRequestDTO;
use App\Training\Application\UseCase\CreateExercise;

final class CreateExerciseController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly CreateExercise $createExercise,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['name']);
        PayloadValidator::validateOptional($data,['notes','videoUrl']);
        PayloadValidator::validateBool($data,['unilateral']);

        // El dueño sale del access token, nunca del cuerpo.
        $exercise = $this->createExercise->execute(new CreateExerciseRequestDTO(
            $this->req->userId(),
            $data['name'],
            $data['notes'] ?? null,
            $data['videoUrl'] ?? null,
            $data['unilateral'],
        ));
        $response = new Response(
            msg: "Ejercicio creado.",
            status_code: 201,
            data: ["exercise"=>ExerciseJson::of($exercise)]
        );
        $response->send();
    }
}
