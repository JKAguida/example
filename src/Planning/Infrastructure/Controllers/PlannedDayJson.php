<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;

/**
 * La forma JSON de un día, la misma en la semana y en la respuesta de cada cambio: la página repinta el día entero.
 *
 * @phpstan-type TemplateJson array{id:string,name:string,customized:bool}
 * @phpstan-type ActivityJson array{id:string,title:string,notes:?string,start:?string,end:?string,color:string,done:bool,templateId:?string}
 */
final class PlannedDayJson {
    private function __construct(){}

    /** @return array{date:string,templates:list<TemplateJson>,activities:list<ActivityJson>} */
    public static function of(PlannedDayResponseDTO $day):array {
        return [
            "date"=>$day->date(),
            "templates"=>array_map(static fn(AppliedTemplateResponseDTO $t) => [
                "id"=>$t->id(),
                "name"=>$t->name(),
                "customized"=>$t->customized(),
            ], $day->templates()),
            "activities"=>array_map(self::activity(...), $day->activities()),
        ];
    }

    /** @return ActivityJson */
    public static function activity(PlannedActivityResponseDTO $activity):array {
        return [
            "id"=>$activity->id(),
            "title"=>$activity->title(),
            "notes"=>$activity->notes(),
            "start"=>$activity->start(),
            "end"=>$activity->end(),
            "color"=>$activity->color(),
            "done"=>$activity->done(),
            "templateId"=>$activity->templateId(),
        ];
    }
}
