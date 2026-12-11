<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\UpdateExerciseRequestDTO;
use App\Training\Application\UseCase\UpdateExercise;

final class UpdateExerciseController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly UpdateExercise $updateExercise,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['id','name']);
        PayloadValidator::validateOptional($data,['notes','videoUrl']);
        PayloadValidator::validateBool($data,['unilateral']);

        // Se manda el ejercicio entero: unas notas o un enlace que no vienen se quitan.
        $exercise = $this->updateExercise->execute(new UpdateExerciseRequestDTO(
            $this->req->userId(),
            $data['id'],
            $data['name'],
            $data['notes'] ?? null,
            $data['videoUrl'] ?? null,
            $data['unilateral'],
        ));
        $response = new Response(
            msg: "Ejercicio actualizado.",
            data: ["exercise"=>ExerciseJson::of($exercise)]
        );
        $response->send();
    }
}
