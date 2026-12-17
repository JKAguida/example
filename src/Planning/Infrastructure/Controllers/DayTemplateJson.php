<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\DTO\TemplateActivityResponseDTO;

/**
 * La forma JSON de una plantilla, la misma en el listado, el alta y el cambio. Cada actividad lleva su id, que el
 * formulario devuelve al editarla.
 *
 * @phpstan-type ActivityJson array{id:string,title:string,notes:?string,start:?string,end:?string,color:string}
 */
final class DayTemplateJson {
    private function __construct(){}

    /** @return array{id:string,name:string,activities:list<ActivityJson>} */
    public static function of(DayTemplateResponseDTO $template):array {
        return [
            "id"=>$template->id(),
            "name"=>$template->name(),
            "activities"=>array_map(static fn(TemplateActivityResponseDTO $a) => [
                "id"=>$a->id(),
                "title"=>$a->title(),
                "notes"=>$a->notes(),
                "start"=>$a->start(),
                "end"=>$a->end(),
                "color"=>$a->color(),
            ], $template->activities()),
        ];
    }
}
