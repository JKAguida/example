<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Application\DTO\GetTrainingStatsRequestDTO;
use App\Training\Application\UseCase\GetTrainingStats;

/**
 * GET /training/stats?timeZone=America/Mexico_City. La zona horaria va en la URL porque un GET no lleva cuerpo; es la
 * única ruta de Training con algo en la URL, y no es un id: la regla de "rutas fijas" va de no poner ids en la ruta.
 */
final class GetTrainingStatsController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly GetTrainingStats $getTrainingStats,
        private readonly Request $req
    ){}

    public function execute(): void {
        $query = $this->req->query();
        PayloadValidator::validate($query, ['timeZone']);
        /** @var array{timeZone:string} $query */
        // El dueño es el usuario del access token, que puso ahí CheckAuthMiddleware.
        $stats = $this->getTrainingStats->execute(new GetTrainingStatsRequestDTO($this->req->userId(), $query['timeZone']));
        $response = new Response(
            msg: "Se han calculado las estadísticas.",
            data: ["stats"=>[
                "timeZone"=>$stats->timeZone(),
                "totalWorkouts"=>$stats->totalWorkouts(),
                "workoutsThisWeek"=>$stats->workoutsThisWeek(),
                "weeklyAverage"=>$stats->weeklyAverage(),
                "averageDurationSeconds"=>$stats->averageDurationSeconds(),
                "setsDone"=>$stats->setsDone(),
                "setsPlanned"=>$stats->setsPlanned(),
                "currentStreakWeeks"=>$stats->currentStreakWeeks(),
                "bestStreakWeeks"=>$stats->bestStreakWeeks(),
            ]]
        );
        $response->send();
    }
}
