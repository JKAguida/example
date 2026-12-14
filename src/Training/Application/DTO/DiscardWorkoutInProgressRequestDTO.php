<?php

namespace App\Training\Application\DTO;

final class DiscardWorkoutInProgressRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $workoutId,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function workoutId():string { return $this->workoutId; }
}
