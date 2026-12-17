<?php

namespace App\Planning\Application\DTO;

/** Una actividad de una plantilla: con su id si ya existía, null si es nueva. */
final class TemplateActivityRequestDTO {
    public function __construct(
        private readonly ?string $id,
        private readonly ActivityRequestDTO $activity,
    ){}

    public function id():?string { return $this->id; }
    public function activity():ActivityRequestDTO { return $this->activity; }
}
