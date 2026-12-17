<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\GetPlannedWeekRequestDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\UseCase\GetPlannedWeek;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

/** GET /planning/week?date=2026-12-16. La fecha va en la URL porque un GET no lleva cuerpo, como la zona en las estadísticas. */
final class GetPlannedWeekController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly GetPlannedWeek $getPlannedWeek,
        private readonly Request $req
    ){}

    public function execute(): void {
        $query = $this->req->query();
        PayloadValidator::validate($query, ['date']);
        /** @var array{date:string} $query */
        $week = $this->getPlannedWeek->execute(new GetPlannedWeekRequestDTO($this->req->userId(), $query['date']));
        $response = new Response(
            msg: "Se ha recuperado la semana.",
            data: ["week"=>[
                "start"=>$week->start(),
                "carriedOver"=>array_map(PlannedDayJson::activity(...), $week->carriedOver()),
                "days"=>array_map(static fn(PlannedDayResponseDTO $day) => PlannedDayJson::of($day), $week->days()),
            ]]
        );
        $response->send();
    }
}
