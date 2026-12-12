<?php

namespace App\Training\Application\DTO;

final class RecordWorkoutRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $routineId,
        private readonly string $startedAt,
        private readonly string $endedAt,
        /** @var list<CompletedSetRequestDTO> */
        private readonly array $completedSets,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function routineId():string { return $this->routineId; }
    /** ISO 8601 en UTC, como lo manda el navegador */
    public function startedAt():string { return $this->startedAt; }
    public function endedAt():string { return $this->endedAt; }
    /** @return list<CompletedSetRequestDTO> las casillas marcadas, en cualquier orden */
    public function completedSets():array { return $this->completedSets; }
}
