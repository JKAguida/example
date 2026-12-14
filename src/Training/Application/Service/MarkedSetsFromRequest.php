<?php

namespace App\Training\Application\Service;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\CompletedSetRequestDTO;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;

/**
 * Lo que comparten RecordWorkout y SaveWorkoutInProgress: convertir las casillas que manda el navegador en MarkedSet,
 * con los tipos y rangos de cada una (repeticiones, peso, lado, id del ejercicio). Sin la base: se llama antes de abrir
 * la transacción. Que cuadren con la rutina lo mira Workout::record(), al terminar.
 */
final class MarkedSetsFromRequest {
    private function __construct(){}

    /**
     * @param list<CompletedSetRequestDTO> $dtos
     * @return list<MarkedSet>
     * @throws InvalidInputException si una casilla no cumple las reglas
     */
    public static function read(array $dtos):array {
        return array_map(self::marked(...), $dtos);
    }

    /** @throws InvalidInputException */
    private static function marked(CompletedSetRequestDTO $set):MarkedSet {
        if (!ExerciseId::isWellFormed($set->exerciseId())) {
            throw new InvalidInputException("Una casilla no dice bien de qué ejercicio es");
        }
        $reps = $set->reps() === null ? null : RepCount::create($set->reps());
        $weight = $set->weightKg() === null ? null : Weight::fromKg($set->weightKg());

        return new MarkedSet($set->entry(), ExerciseId::fromString($set->exerciseId()), new CompletedSet($set->set(), Side::fromRequest($set->side()), $reps, $weight));
    }
}
