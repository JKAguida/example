<?php

namespace App\Planning\Application\DTO;

/** Lo que trae el evento: de quién es la plantilla y qué día era "hoy" para esa persona. */
final class ClearDeletedTemplateFromDaysRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $templateId,
        private readonly string $today,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function templateId():string { return $this->templateId; }
    public function today():string { return $this->today; }
}
