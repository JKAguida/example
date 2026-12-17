<?php

namespace App\Planning\Domain\ValueObject;

/**
 * Lo que se sabe de una actividad, esté en una plantilla o en un día: título, notas, horario (null es sin hora) y
 * color. Es lo que se copia de la plantilla al día al aplicarla; como no cambia, la copia puede ser el mismo objeto.
 */
final class ActivityDetails {
    public function __construct(
        private readonly ActivityTitle $title,
        private readonly ?ActivityNotes $notes,
        private readonly ?TimeSlot $timeSlot,
        private readonly ActivityColor $color,
    ){}

    public function title() : ActivityTitle { return $this->title; }
    public function notes() : ?ActivityNotes { return $this->notes; }
    public function timeSlot() : ?TimeSlot { return $this->timeSlot; }
    public function color() : ActivityColor { return $this->color; }
}
