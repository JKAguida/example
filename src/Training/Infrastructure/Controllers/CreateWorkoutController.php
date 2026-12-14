<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\RecordWorkoutRequestDTO;
use App\Training\Application\UseCase\RecordWorkout;

/**
 * POST /training/workouts/create ("Terminar rutina") con `id` (el UUIDv7 que generó el navegador al iniciar),
 * `routineId`, `startedAt` y `endedAt` (texto), `version` (la de la sesión en curso de la que parte; null si nunca la
 * subió) y `completedSets`. Terminar dos veces con el mismo id devuelve la sesión ya guardada.
 */
final class CreateWorkoutController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly RecordWorkout $recordWorkout,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['id','routineId','startedAt','endedAt']);
        PayloadValidator::validateList($data,['completedSets']);

        $workout = $this->recordWorkout->execute(new RecordWorkoutRequestDTO(
            $this->req->userId(),
            $data['id'],
            $data['routineId'],
            $data['startedAt'],
            $data['endedAt'],
            WorkoutVersionJson::read($data),
            CompletedSetsJson::read($data['completedSets']),
        ));
        $response = new Response(
            msg: "Sesión guardada.",
            status_code: 201,
            data: ["workout"=>WorkoutJson::of($workout)]
        );
        $response->send();
    }
}
