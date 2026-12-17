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

    /**
     * El orden de las actividades de un día: primero las que no tienen hora; después, por inicio. A igualdad, por título
     * sin distinguir mayúsculas. Si da 0, quien ordena desempata por el id.
     *
     * @return int negativo si esta va antes, positivo si va después
     */
    public function compareTo(ActivityDetails $other) : int {
        // '' va antes que cualquier hora, y con HH:MM el orden alfabético es el del reloj.
        return strcmp($this->timeSlot?->start() ?? '', $other->timeSlot?->start() ?? '')
            ?: strcmp(mb_strtolower($this->title->value(), 'UTF-8'), mb_strtolower($other->title->value(), 'UTF-8'));
    }

    public function title() : ActivityTitle { return $this->title; }
    public function notes() : ?ActivityNotes { return $this->notes; }
    public function timeSlot() : ?TimeSlot { return $this->timeSlot; }
    public function color() : ActivityColor { return $this->color; }
}
