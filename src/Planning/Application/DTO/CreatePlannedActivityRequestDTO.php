<?php

namespace App\Planning\Application\DTO;

final class CreatePlannedActivityRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $date,
        private readonly ActivityRequestDTO $activity,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function date():string { return $this->date; }
    public function activity():ActivityRequestDTO { return $this->activity; }
}
