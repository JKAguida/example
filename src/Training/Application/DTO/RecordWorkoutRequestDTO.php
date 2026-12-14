<?php

namespace App\Training\Application\DTO;

final class RecordWorkoutRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $workoutId,
        private readonly string $routineId,
        private readonly string $startedAt,
        private readonly string $endedAt,
        private readonly ?int $version,
        /** @var list<CompletedSetRequestDTO> */
        private readonly array $completedSets,
    ){}

    public function ownerId():string { return $this->ownerId; }
    /** El que generó el navegador al pulsar "Iniciar rutina" */
    public function workoutId():string { return $this->workoutId; }
    public function routineId():string { return $this->routineId; }
    /** ISO 8601 en UTC, como lo manda el navegador */
    public function startedAt():string { return $this->startedAt; }
    public function endedAt():string { return $this->endedAt; }
    /** La versión de la sesión en curso de la que parte el dispositivo; null si nunca la subió */
    public function version():?int { return $this->version; }
    /** @return list<CompletedSetRequestDTO> las casillas marcadas, en cualquier orden */
    public function completedSets():array { return $this->completedSets; }
}
