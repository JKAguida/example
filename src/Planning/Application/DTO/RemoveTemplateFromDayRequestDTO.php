<?php

namespace App\Planning\Application\DTO;

final class RemoveTemplateFromDayRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $date,
        private readonly string $templateId,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function date():string { return $this->date; }
    public function templateId():string { return $this->templateId; }
}
