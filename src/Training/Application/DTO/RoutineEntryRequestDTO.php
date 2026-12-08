<?php

namespace App\Training\Application\DTO;

/** Una entrada tal como la manda el cliente. Los tipos ya los comprobó el controller; los rangos, los value objects. */
final class RoutineEntryRequestDTO {
    public function __construct(
        private readonly string $exerciseId,
        private readonly int $sets,
        private readonly int $repsMin,
        private readonly int $repsMax,
        private readonly int|float|null $weightKg,
    ){}

    public function exerciseId():string { return $this->exerciseId; }
    public function sets():int { return $this->sets; }
    public function repsMin():int { return $this->repsMin; }
    public function repsMax():int { return $this->repsMax; }
    public function weightKg():int|float|null { return $this->weightKg; }
}
