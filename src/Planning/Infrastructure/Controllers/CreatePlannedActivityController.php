<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\CreatePlannedActivityRequestDTO;
use App\Planning\Application\UseCase\CreatePlannedActivity;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class CreatePlannedActivityController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly CreatePlannedActivity $createPlannedActivity,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['date','title','color']);
        PayloadValidator::validateOptional($data,['notes','start','end']);

        $day = $this->createPlannedActivity->execute(new CreatePlannedActivityRequestDTO($this->req->userId(), $data['date'], new ActivityRequestDTO(
            $data['title'],
            $data['notes'] ?? null,
            $data['start'] ?? null,
            $data['end'] ?? null,
            $data['color'],
        )));
        $response = new Response(
            status_code: 201,
            msg: "Actividad añadida.",
            data: ["day"=>PlannedDayJson::of($day)]
        );
        $response->send();
    }
}
