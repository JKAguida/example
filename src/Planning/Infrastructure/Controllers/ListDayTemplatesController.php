<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\UseCase\ListDayTemplates;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;

final class ListDayTemplatesController implements RequiresAuthenticationInterface,HandlerInterface {
    public function __construct(
        private readonly ListDayTemplates $listDayTemplates,
        private readonly Request $req
    ){}

    public function execute(): void {
        // El dueño es el usuario del access token, que puso ahí CheckAuthMiddleware.
        $templates = $this->listDayTemplates->execute($this->req->userId());
        $response = new Response(
            msg: "Se han recuperado las plantillas.",
            data: ["templates"=>array_map(DayTemplateJson::of(...), $templates)]
        );
        $response->send();
    }
}
