<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\CompletedSetRequestDTO;

/**
 * Lee las casillas marcadas de una sesión del cuerpo JSON, como RoutineEntriesJson con las entradas de una rutina:
 * presencia y tipo. `entry` y `set` son enteros JSON (`0`, no `"0"` ni `0.0`); `exerciseId` es texto; `side` es
 * texto o null y puede faltar (un ejercicio bilateral); `reps` es un entero o null y puede faltar; `weightKg` es un
 * número (entero o con decimales) o null y puede faltar, como en las entradas de una rutina. Si un valor vale
 * lo deciden el caso de uso y el dominio. El mensaje, para el log, dice qué casilla y qué campos, sin los valores.
 */
final class CompletedSetsJson {
    private const INTEGERS = ['entry', 'set'];

    private function __construct(){}

    /**
     * @param list<mixed> $sets la lista ya comprobada por PayloadValidator::validateList()
     * @return list<CompletedSetRequestDTO>
     * @throws InvalidInputException si una casilla no es un objeto o un campo falta o es de otro tipo
     */
    public static function read(array $sets):array {
        $dtos = [];
        foreach ($sets as $index => $set) {
            // Un objeto JSON llega como array con claves de texto. El objeto vacío ({}) llega como [], que es una
            // lista: sale abajo, por los campos que le faltan.
            if (!is_array($set) || ($set !== [] && array_is_list($set))) {
                throw new InvalidInputException("La casilla $index de la sesión no es un objeto");
            }
            $wrong = [];
            foreach (self::INTEGERS as $field) {
                if (!isset($set[$field]) || !is_int($set[$field])) $wrong[] = $field;
            }
            $side = $set['side'] ?? null;
            if ($side !== null && !is_string($side)) $wrong[] = 'side';
            if (!isset($set['exerciseId']) || !is_string($set['exerciseId'])) $wrong[] = 'exerciseId';
            $reps = $set['reps'] ?? null;
            if ($reps !== null && !is_int($reps)) $wrong[] = 'reps';
            $weight = $set['weightKg'] ?? null;
            if ($weight !== null && !is_int($weight) && !is_float($weight)) $wrong[] = 'weightKg';
            if ($wrong !== []) {
                throw new InvalidInputException("Casilla $index de la sesión, campos que faltan o tienen otro tipo: " . json_encode($wrong));
            }
            /** @var array{entry:int,set:int,exerciseId:string} $set */
            $dtos[] = new CompletedSetRequestDTO($set['entry'], $set['set'], $side, $set['exerciseId'], $reps, $weight);
        }
        return $dtos;
    }
}
