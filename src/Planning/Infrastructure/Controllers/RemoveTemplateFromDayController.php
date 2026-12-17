<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\RemoveTemplateFromDayRequestDTO;
use App\Planning\Application\UseCase\RemoveTemplateFromDay;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class RemoveTemplateFromDayController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly RemoveTemplateFromDay $removeTemplateFromDay,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['date','templateId']);

        $day = $this->removeTemplateFromDay->execute(new RemoveTemplateFromDayRequestDTO($this->req->userId(), $data['date'], $data['templateId']));
        $response = new Response(
            msg: "Plantilla quitada.",
            data: ["day"=>PlannedDayJson::of($day)]
        );
        $response->send();
    }
}
