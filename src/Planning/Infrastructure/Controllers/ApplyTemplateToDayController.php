<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\ApplyTemplateToDayRequestDTO;
use App\Planning\Application\UseCase\ApplyTemplateToDay;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class ApplyTemplateToDayController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly ApplyTemplateToDay $applyTemplateToDay,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['date','templateId']);

        $day = $this->applyTemplateToDay->execute(new ApplyTemplateToDayRequestDTO($this->req->userId(), $data['date'], $data['templateId']));
        $response = new Response(
            msg: "Plantilla aplicada.",
            data: ["day"=>PlannedDayJson::of($day)]
        );
        $response->send();
    }
}
