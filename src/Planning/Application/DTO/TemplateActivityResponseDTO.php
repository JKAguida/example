<?php

namespace App\Planning\Application\DTO;
use App\Planning\Domain\ValueObject\TemplateActivity;

/** Una actividad de plantilla tal como sale hacia fuera. Sin hora, start y end son null los dos. */
final class TemplateActivityResponseDTO {
    private function __construct(
        private readonly string $id,
        private readonly string $title,
        private readonly ?string $notes,
        private readonly ?string $start,
        private readonly ?string $end,
        private readonly string $color,
    ){}

    public static function of(TemplateActivity $activity):self {
        $details = $activity->details();
        return new self(
            $activity->id()->value(),
            $details->title()->value(),
            $details->notes()?->value(),
            $details->timeSlot()?->start(),
            $details->timeSlot()?->end(),
            $details->color()->value,
        );
    }

    public function id():string { return $this->id; }
    public function title():string { return $this->title; }
    public function notes():?string { return $this->notes; }
    public function start():?string { return $this->start; }
    public function end():?string { return $this->end; }
    public function color():string { return $this->color; }
}
