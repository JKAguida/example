<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\DeletePlannedActivityRequestDTO;
use App\Planning\Application\UseCase\DeletePlannedActivity;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class DeletePlannedActivityController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly DeletePlannedActivity $deletePlannedActivity,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['date','activityId']);

        $day = $this->deletePlannedActivity->execute(new DeletePlannedActivityRequestDTO($this->req->userId(), $data['date'], $data['activityId']));
        $response = new Response(
            msg: "Actividad eliminada.",
            data: ["day"=>PlannedDayJson::of($day)]
        );
        $response->send();
    }
}
