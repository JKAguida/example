<?php

namespace App\Planning\Domain\ValueObject;

/**
 * Una actividad de un día planificado: lo que es (ActivityDetails), si ya se hizo y, si se copió de una plantilla, su
 * origen. No cambia: cada método devuelve otra con el mismo id, y quien decide cuándo es PlannedDay.
 */
final class PlannedActivity {
    public function __construct(
        private readonly PlannedActivityId $id,
        private readonly ActivityDetails $details,
        private readonly bool $done,
        private readonly ?ActivityOrigin $origin,
    ){}

    public function withDetails(ActivityDetails $details) : self {
        return new self($this->id, $details, $this->done, $this->origin);
    }

    public function withDone(bool $done) : self {
        return new self($this->id, $this->details, $done, $this->origin);
    }

    /** La misma, pero suelta: ya no viene de ninguna plantilla. */
    public function detached() : self {
        return new self($this->id, $this->details, $this->done, null);
    }

    public function comesFrom(DayTemplateId $templateId) : bool {
        return $this->origin !== null && $this->origin->templateId()->equals($templateId);
    }

    public function id() : PlannedActivityId { return $this->id; }
    public function details() : ActivityDetails { return $this->details; }
    public function isDone() : bool { return $this->done; }
    /** null si es suelta */
    public function origin() : ?ActivityOrigin { return $this->origin; }
}
