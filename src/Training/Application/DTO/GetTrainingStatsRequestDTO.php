<?php

namespace App\Training\Application\DTO;

final class GetTrainingStatsRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $timeZone,
    ){}

    public function ownerId():string { return $this->ownerId; }
    /** El nombre IANA que da el navegador ("America/Mexico_City"), sin validar todavía */
    public function timeZone():string { return $this->timeZone; }
}
