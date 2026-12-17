<?php

namespace App\Planning\Infrastructure\Controllers;
use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\TemplateActivityRequestDTO;
use App\Shared\Domain\Exception\InvalidInputException;

/**
 * Lee las actividades de una plantilla del cuerpo JSON: `{id, title, notes, start, end, color}`. Es lo que
 * PayloadValidator hace con los textos, para los campos de cada actividad: presencia y tipo. El título y el color tienen
 * que estar; los demás pueden faltar o venir en null. Que cada valor valga lo deciden los value objects. El mensaje, para
 * el log, dice qué actividad y qué campos, sin copiar los valores.
 */
final class TemplateActivitiesJson {
    private const REQUIRED = ['title', 'color'];
    private const OPTIONAL = ['id', 'notes', 'start', 'end'];

    private function __construct(){}

    /**
     * @param list<mixed> $activities la lista ya comprobada por PayloadValidator::validateList()
     * @return list<TemplateActivityRequestDTO>
     * @throws InvalidInputException si una actividad no es un objeto o un campo falta o es de otro tipo
     */
    public static function read(array $activities):array {
        $dtos = [];
        foreach ($activities as $index => $activity) {
            // Un objeto JSON llega como array con claves de texto. El vacío ({}) llega como [] y sale abajo, por los
            // campos que le faltan.
            if (!is_array($activity) || ($activity !== [] && array_is_list($activity))) {
                throw new InvalidInputException("La actividad $index de la plantilla no es un objeto");
            }
            $wrong = [
                ...array_filter(self::REQUIRED, static fn(string $field) => !is_string($activity[$field] ?? null)),
                ...array_filter(self::OPTIONAL, static fn(string $field) => isset($activity[$field]) && !is_string($activity[$field])),
            ];
            if ($wrong !== []) {
                throw new InvalidInputException("Actividad $index de la plantilla, campos que faltan o no son texto: " . json_encode($wrong));
            }
            /** @var array{id?:?string,title:string,notes?:?string,start?:?string,end?:?string,color:string} $activity */
            $dtos[] = new TemplateActivityRequestDTO($activity['id'] ?? null, new ActivityRequestDTO(
                $activity['title'],
                $activity['notes'] ?? null,
                $activity['start'] ?? null,
                $activity['end'] ?? null,
                $activity['color'],
            ));
        }
        return $dtos;
    }
}
