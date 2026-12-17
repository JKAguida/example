<?php

namespace App\Planning\Application\DTO;

final class CreateDayTemplateRequestDTO {
    /** @param list<ActivityRequestDTO> $activities */
    public function __construct(
        private readonly string $ownerId,
        private readonly string $name,
        private readonly array $activities,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function name():string { return $this->name; }
    /** @return list<ActivityRequestDTO> */
    public function activities():array { return $this->activities; }
}
