<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\RoutineEntryRequestDTO;

/**
 * Lee las entradas de una rutina del cuerpo JSON. Es lo que PayloadValidator hace con los textos, para los
 * campos de cada entrada: presencia y tipo. Los números tienen que ser enteros JSON (`8`, no `"8"` ni `8.0`);
 * el peso puede faltar, venir en null o ser un número con decimales. Que cada valor esté en su rango lo deciden
 * los value objects. El mensaje, para el log, dice qué entrada y qué campos, sin copiar los valores.
 */
final class RoutineEntriesJson {
    private const INTEGERS = ['sets', 'repsMin', 'repsMax'];

    private function __construct(){}

    /**
     * @param list<mixed> $entries la lista ya comprobada por PayloadValidator::validateList()
     * @return list<RoutineEntryRequestDTO>
     * @throws InvalidInputException si una entrada no es un objeto o un campo falta o es de otro tipo
     */
    public static function read(array $entries):array {
        $dtos = [];
        foreach ($entries as $index => $entry) {
            // Un objeto JSON llega como array con claves de texto; una lista o un valor suelto no es una entrada.
            // El objeto vacío ({}) llega como [], que es una lista: sale abajo, por los campos que le faltan.
            if (!is_array($entry) || ($entry !== [] && array_is_list($entry))) {
                throw new InvalidInputException("La entrada $index de la rutina no es un objeto");
            }
            $wrong = [];
            if (!isset($entry['exerciseId']) || !is_string($entry['exerciseId'])) $wrong[] = 'exerciseId';
            foreach (self::INTEGERS as $field) {
                if (!isset($entry[$field]) || !is_int($entry[$field])) $wrong[] = $field;
            }
            $weight = $entry['weightKg'] ?? null;
            if ($weight !== null && !is_int($weight) && !is_float($weight)) $wrong[] = 'weightKg';
            if ($wrong !== []) {
                throw new InvalidInputException("Entrada $index de la rutina, campos que faltan o tienen otro tipo: " . json_encode($wrong));
            }
            /** @var array{exerciseId:string,sets:int,repsMin:int,repsMax:int} $entry */
            $dtos[] = new RoutineEntryRequestDTO($entry['exerciseId'], $entry['sets'], $entry['repsMin'], $entry['repsMax'], $weight);
        }
        return $dtos;
    }
}
