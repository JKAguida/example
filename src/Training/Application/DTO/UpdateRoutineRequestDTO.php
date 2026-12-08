<?php

namespace App\Training\Application\DTO;

final class UpdateRoutineRequestDTO {
    /** @param list<RoutineEntryRequestDTO> $entries */
    public function __construct(
        private readonly string $ownerId,
        private readonly string $routineId,
        private readonly string $name,
        private readonly array $entries,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function routineId():string { return $this->routineId; }
    public function name():string { return $this->name; }
    /** @return list<RoutineEntryRequestDTO> */
    public function entries():array { return $this->entries; }
}
