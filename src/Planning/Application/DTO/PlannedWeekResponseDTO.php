<?php

namespace App\Planning\Application\DTO;

/** Una semana entera, de domingo a sábado, con sus siete días aunque estén vacíos. */
final class PlannedWeekResponseDTO {
    /**
     * @param list<PlannedActivityResponseDTO> $carriedOver
     * @param list<PlannedDayResponseDTO> $days
     */
    public function __construct(
        private readonly string $start,
        private readonly array $carriedOver,
        private readonly array $days,
    ){}

    /** El domingo */
    public function start():string { return $this->start; }
    /** @return list<PlannedActivityResponseDTO> las del sábado anterior que siguen en el domingo */
    public function carriedOver():array { return $this->carriedOver; }
    /** @return list<PlannedDayResponseDTO> */
    public function days():array { return $this->days; }
}
