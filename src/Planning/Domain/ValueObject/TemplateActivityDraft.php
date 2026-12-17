<?php

namespace App\Planning\Domain\ValueObject;

/**
 * Una actividad tal como la manda el formulario al editar una plantilla: con su id si ya existía, sin él (null) si es
 * nueva. Que el id sea de esa plantilla lo comprueba TemplateActivities::edited().
 */
final class TemplateActivityDraft {
    public function __construct(
        private readonly ?TemplateActivityId $id,
        private readonly ActivityDetails $details,
    ){}

    public function id() : ?TemplateActivityId { return $this->id; }
    public function details() : ActivityDetails { return $this->details; }
}
