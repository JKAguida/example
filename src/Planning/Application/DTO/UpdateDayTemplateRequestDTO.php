<?php

namespace App\Planning\Application\DTO;

final class UpdateDayTemplateRequestDTO {
    /** @param list<TemplateActivityRequestDTO> $activities */
    public function __construct(
        private readonly string $ownerId,
        private readonly string $templateId,
        private readonly string $name,
        private readonly array $activities,
        private readonly string $timeZone,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function templateId():string { return $this->templateId; }
    public function name():string { return $this->name; }
    /** @return list<TemplateActivityRequestDTO> */
    public function activities():array { return $this->activities; }
    public function timeZone():string { return $this->timeZone; }
}
