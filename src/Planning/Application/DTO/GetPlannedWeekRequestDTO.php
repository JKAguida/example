<?php

namespace App\Planning\Application\DTO;

/** La fecha es cualquiera de la semana que se pide. */
final class GetPlannedWeekRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $date,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function date():string { return $this->date; }
}
