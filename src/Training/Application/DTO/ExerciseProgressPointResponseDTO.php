<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\ValueObject\ExerciseProgressPoint;

/** Un punto del progreso de un ejercicio tal como sale hacia fuera: la fecha en ISO 8601 UTC y los kilos con decimales. */
final class ExerciseProgressPointResponseDTO {
    private const ISO_UTC = 'Y-m-d\TH:i:s\Z';

    private function __construct(
        private readonly string $workoutId,
        private readonly string $startedAt,
        private readonly int $setsDone,
        private readonly int $totalReps,
        private readonly ?float $maxWeightKg,
        private readonly ?float $volumeKg,
    ){}

    public static function of(ExerciseProgressPoint $point):self {
        $volume = $point->volumeHundredths();
        return new self(
            $point->workoutId()->value(),
            $point->startedAt()->format(self::ISO_UTC),
            $point->setsDone(),
            $point->totalReps(),
            $point->maxWeight()?->kg(),
            // Se suma en centésimas y se divide una sola vez al final: sin errores de coma flotante acumulados.
            $volume === null ? null : $volume / 100,
        );
    }

    public function workoutId():string { return $this->workoutId; }
    public function startedAt():string { return $this->startedAt; }
    public function setsDone():int { return $this->setsDone; }
    public function totalReps():int { return $this->totalReps; }
    /** null si ninguna serie marcada lleva peso */
    public function maxWeightKg():?float { return $this->maxWeightKg; }
    /** null si ninguna serie tiene repeticiones y peso a la vez */
    public function volumeKg():?float { return $this->volumeKg; }
}
