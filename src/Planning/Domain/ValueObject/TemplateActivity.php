<?php

namespace App\Planning\Domain\ValueObject;

/**
 * Una actividad de una plantilla. Su id se conserva al editar la plantilla: cada copia en un día lo recuerda, y así se
 * sabe que una actividad ya hecha viene de esta y no hay que volver a añadirla.
 */
final class TemplateActivity {
    public function __construct(
        private readonly TemplateActivityId $id,
        private readonly ActivityDetails $details,
    ){}

    public function id() : TemplateActivityId { return $this->id; }
    public function details() : ActivityDetails { return $this->details; }
}
