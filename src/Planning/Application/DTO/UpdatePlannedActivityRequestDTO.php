<?php

namespace App\Planning\Application\DTO;

final class UpdatePlannedActivityRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $date,
        private readonly string $activityId,
        private readonly ActivityRequestDTO $activity,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function date():string { return $this->date; }
    public function activityId():string { return $this->activityId; }
    public function activity():ActivityRequestDTO { return $this->activity; }
}
