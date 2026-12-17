<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\UpdateDayTemplateRequestDTO;
use App\Planning\Application\UseCase\UpdateDayTemplate;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class UpdateDayTemplateController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly UpdateDayTemplate $updateDayTemplate,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['templateId','name','timeZone']);
        PayloadValidator::validateList($data,['activities']);

        // Se manda la plantilla entera: la lista recibida sustituye a la guardada.
        $template = $this->updateDayTemplate->execute(new UpdateDayTemplateRequestDTO(
            $this->req->userId(),
            $data['templateId'],
            $data['name'],
            TemplateActivitiesJson::read($data['activities']),
            $data['timeZone'],
        ));
        $response = new Response(
            msg: "Plantilla actualizada.",
            data: ["template"=>DayTemplateJson::of($template)]
        );
        $response->send();
    }
}
