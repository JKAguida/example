<?php

namespace App\Planning\Application\DTO;
use App\Planning\Domain\Entity\DayTemplate;

/** Una plantilla tal como sale hacia fuera: sin el dueño, que es siempre quien pregunta. */
final class DayTemplateResponseDTO {
    /** @param list<TemplateActivityResponseDTO> $activities */
    private function __construct(
        private readonly string $id,
        private readonly string $name,
        private readonly array $activities,
    ){}

    public static function of(DayTemplate $template):self {
        return new self(
            $template->id()->value(),
            $template->name()->value(),
            array_map(TemplateActivityResponseDTO::of(...), $template->activities()->all()),
        );
    }

    public function id():string { return $this->id; }
    public function name():string { return $this->name; }
    /** @return list<TemplateActivityResponseDTO> en el orden del día */
    public function activities():array { return $this->activities; }
}
