<?php

namespace App\Planning\Application\DTO;

final class DeleteDayTemplateRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $templateId,
        private readonly string $timeZone,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function templateId():string { return $this->templateId; }
    public function timeZone():string { return $this->timeZone; }
}
