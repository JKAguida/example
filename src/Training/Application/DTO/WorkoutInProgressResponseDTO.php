<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\ValueObject\RoutineName;

/**
 * La sesión en curso tal como sale hacia fuera: sin el dueño, que es siempre quien pregunta, y con el nombre de su
 * rutina, para que otra página diga cuál está en curso. Inicio en ISO 8601 UTC.
 */
final class WorkoutInProgressResponseDTO {
    private const ISO_UTC = 'Y-m-d\TH:i:s\Z';

    /** @param list<MarkedSetResponseDTO> $completedSets */
    private function __construct(
        private readonly string $id,
        private readonly string $routineId,
        private readonly string $routineName,
        private readonly string $startedAt,
        private readonly int $version,
        private readonly array $completedSets,
    ){}

    public static function of(WorkoutInProgress $workout, RoutineName $routineName):self {
        return new self(
            $workout->id()->value(),
            $workout->routineId()->value(),
            $routineName->value(),
            $workout->startedAt()->value()->format(self::ISO_UTC),
            $workout->version(),
            array_map(MarkedSetResponseDTO::of(...), $workout->marked()),
        );
    }

    public function id():string { return $this->id; }
    public function routineId():string { return $this->routineId; }
    public function routineName():string { return $this->routineName; }
    public function startedAt():string { return $this->startedAt; }
    public function version():int { return $this->version; }
    /** @return list<MarkedSetResponseDTO> por entrada, serie y lado */
    public function completedSets():array { return $this->completedSets; }
}
