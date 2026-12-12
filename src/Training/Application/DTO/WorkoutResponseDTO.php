<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\Entity\Workout;

/** Una sesión tal como sale hacia fuera: sin el dueño, que es siempre quien pregunta. Fechas en ISO 8601 UTC. */
final class WorkoutResponseDTO {
    private const ISO_UTC = 'Y-m-d\TH:i:s\Z';

    private function __construct(
        private readonly string $id,
        private readonly ?string $routineId,
        private readonly string $routineName,
        private readonly string $startedAt,
        private readonly string $endedAt,
        private readonly int $durationSeconds,
        /** @var list<WorkoutEntryResponseDTO> */
        private readonly array $entries,
    ){}

    public static function of(Workout $workout):self {
        $period = $workout->period();
        return new self(
            $workout->id()->value(),
            $workout->routineId()?->value(),
            $workout->routineName()->value(),
            $period->startedAt()->format(self::ISO_UTC),
            $period->endedAt()->format(self::ISO_UTC),
            $period->durationSeconds(),
            array_map(WorkoutEntryResponseDTO::of(...), $workout->entries()),
        );
    }

    public function id():string { return $this->id; }
    /** null si la rutina se borró después */
    public function routineId():?string { return $this->routineId; }
    public function routineName():string { return $this->routineName; }
    public function startedAt():string { return $this->startedAt; }
    public function endedAt():string { return $this->endedAt; }
    public function durationSeconds():int { return $this->durationSeconds; }
    /** @return list<WorkoutEntryResponseDTO> vacía en las sesiones de antes de guardar las series */
    public function entries():array { return $this->entries; }
}
