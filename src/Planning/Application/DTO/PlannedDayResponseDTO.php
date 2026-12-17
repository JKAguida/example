<?php

namespace App\Planning\Application\DTO;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\PlannedActivity;

/**
 * Un día tal como sale hacia fuera. Los días pasados y los retocados conservan la referencia a una plantilla borrada; aquí
 * esa plantilla no sale, y sus actividades salen como sueltas.
 */
final class PlannedDayResponseDTO {
    /**
     * @param list<AppliedTemplateResponseDTO> $templates
     * @param list<PlannedActivityResponseDTO> $activities
     */
    private function __construct(
        private readonly string $date,
        private readonly array $templates,
        private readonly array $activities,
    ){}

    /** @param array<string,DayTemplateName> $templateNames las plantillas que existen, por su id */
    public static function of(PlannedDay $day, array $templateNames):self {
        $templates = [];
        foreach ($day->templates() as $template) {
            $id = $template->templateId()->value();
            if (isset($templateNames[$id])) {
                $templates[] = new AppliedTemplateResponseDTO($id, $templateNames[$id]->value(), $template->isCustomized());
            }
        }
        return new self(
            $day->date()->value(),
            $templates,
            array_map(static fn(PlannedActivity $a) => PlannedActivityResponseDTO::of($a, $templateNames), $day->activities()),
        );
    }

    public function date():string { return $this->date; }
    /** @return list<AppliedTemplateResponseDTO> */
    public function templates():array { return $this->templates; }
    /** @return list<PlannedActivityResponseDTO> primero las que no tienen hora; después, por inicio */
    public function activities():array { return $this->activities; }
}
