<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\MarkPlannedActivityRequestDTO;
use App\Planning\Application\UseCase\MarkPlannedActivity;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class MarkPlannedActivityController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly MarkPlannedActivity $markPlannedActivity,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['date','activityId']);
        PayloadValidator::validateBool($data,['done']);

        $day = $this->markPlannedActivity->execute(new MarkPlannedActivityRequestDTO($this->req->userId(), $data['date'], $data['activityId'], $data['done']));
        $response = new Response(
            msg: $data['done'] ? "Actividad hecha." : "Actividad pendiente.",
            data: ["day"=>PlannedDayJson::of($day)]
        );
        $response->send();
    }
}
