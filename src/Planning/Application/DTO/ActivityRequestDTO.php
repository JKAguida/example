<?php

namespace App\Planning\Application\DTO;

/** Los datos de una actividad tal como los manda el cliente. Los tipos ya los comprobó el controller; las reglas, los value objects. */
final class ActivityRequestDTO {
    public function __construct(
        private readonly string $title,
        private readonly ?string $notes,
        private readonly ?string $start,
        private readonly ?string $end,
        private readonly string $color,
    ){}

    public function title():string { return $this->title; }
    public function notes():?string { return $this->notes; }
    public function start():?string { return $this->start; }
    public function end():?string { return $this->end; }
    public function color():string { return $this->color; }
}
