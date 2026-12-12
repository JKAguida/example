<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\RecordWorkoutRequestDTO;
use App\Training\Application\UseCase\RecordWorkout;

final class CreateWorkoutController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly RecordWorkout $recordWorkout,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['routineId','startedAt','endedAt']);
        PayloadValidator::validateList($data,['completedSets']);

        $workout = $this->recordWorkout->execute(new RecordWorkoutRequestDTO(
            $this->req->userId(),
            $data['routineId'],
            $data['startedAt'],
            $data['endedAt'],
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
