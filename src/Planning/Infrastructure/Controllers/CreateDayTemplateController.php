<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\CreateDayTemplateRequestDTO;
use App\Planning\Application\DTO\TemplateActivityRequestDTO;
use App\Planning\Application\UseCase\CreateDayTemplate;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class CreateDayTemplateController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly CreateDayTemplate $createDayTemplate,
        private readonly Request $req
    ){}

    public function execute(): void {
        $data = $this->req->body();
        PayloadValidator::validate($data,['name']);
        PayloadValidator::validateList($data,['activities']);

        // Todas son nuevas: si alguna trae un id, no se usa.
        $template = $this->createDayTemplate->execute(new CreateDayTemplateRequestDTO(
            $this->req->userId(),
            $data['name'],
            array_map(static fn(TemplateActivityRequestDTO $a) => $a->activity(), TemplateActivitiesJson::read($data['activities'])),
        ));
        $response = new Response(
            msg: "Plantilla creada.",
            status_code: 201,
            data: ["template"=>DayTemplateJson::of($template)]
        );
        $response->send();
    }
}
