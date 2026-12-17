<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\UpdatePlannedActivityRequestDTO;
use App\Planning\Application\UseCase\UpdatePlannedActivity;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class UpdatePlannedActivityController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly UpdatePlannedActivity $updatePlannedActivity,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['date','activityId','title','color']);
        PayloadValidator::validateOptional($data,['notes','start','end']);

        // Se manda la actividad entera: lo que no venga (notas, hora) se queda vacío.
        $day = $this->updatePlannedActivity->execute(new UpdatePlannedActivityRequestDTO($this->req->userId(), $data['date'], $data['activityId'], new ActivityRequestDTO(
            $data['title'],
            $data['notes'] ?? null,
            $data['start'] ?? null,
            $data['end'] ?? null,
            $data['color'],
        )));
        $response = new Response(
            msg: "Actividad actualizada.",
            data: ["day"=>PlannedDayJson::of($day)]
        );
        $response->send();
    }
}
