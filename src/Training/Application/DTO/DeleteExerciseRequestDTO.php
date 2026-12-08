<?php

namespace App\Training\Application\DTO;

final class DeleteExerciseRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $exerciseId,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function exerciseId():string { return $this->exerciseId; }
}
