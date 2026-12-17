<?php

namespace App\Planning\Application\DTO;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\PlannedActivity;

/** Una actividad de un día tal como sale hacia fuera. Sin hora, start y end son null los dos. */
final class PlannedActivityResponseDTO {
    private function __construct(
        private readonly string $id,
        private readonly string $title,
        private readonly ?string $notes,
        private readonly ?string $start,
        private readonly ?string $end,
        private readonly string $color,
        private readonly bool $done,
        private readonly ?string $templateId,
    ){}

    /** @param array<string,DayTemplateName> $templateNames las plantillas que existen, por su id */
    public static function of(PlannedActivity $activity, array $templateNames):self {
        $details = $activity->details();
        $templateId = $activity->origin()?->templateId()->value();
        return new self(
            $activity->id()->value(),
            $details->title()->value(),
            $details->notes()?->value(),
            $details->timeSlot()?->start(),
            $details->timeSlot()?->end(),
            $details->color()->value,
            $activity->isDone(),
            $templateId !== null && isset($templateNames[$templateId]) ? $templateId : null,
        );
    }

    public function id():string { return $this->id; }
    public function title():string { return $this->title; }
    public function notes():?string { return $this->notes; }
    public function start():?string { return $this->start; }
    public function end():?string { return $this->end; }
    public function color():string { return $this->color; }
    public function done():bool { return $this->done; }
    /** null si es suelta o si su plantilla ya no existe */
    public function templateId():?string { return $this->templateId; }
}
