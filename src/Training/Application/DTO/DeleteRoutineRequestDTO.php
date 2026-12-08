<?php

namespace App\Training\Application\DTO;

final class DeleteRoutineRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $routineId,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function routineId():string { return $this->routineId; }
}
