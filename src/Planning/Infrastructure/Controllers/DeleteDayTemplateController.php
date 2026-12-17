<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\DeleteDayTemplateRequestDTO;
use App\Planning\Application\UseCase\DeleteDayTemplate;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class DeleteDayTemplateController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly DeleteDayTemplate $deleteDayTemplate,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['templateId','timeZone']);

        $this->deleteDayTemplate->execute(new DeleteDayTemplateRequestDTO($this->req->userId(), $data['templateId'], $data['timeZone']));
        $response = new Response(msg: "Plantilla eliminada.");
        $response->send();
    }
}
