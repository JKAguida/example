<?php

namespace App\Planning\Domain\Entity;
use App\Planning\Domain\Events\DayTemplateDeleted;
use App\Planning\Domain\Events\DayTemplateUpdated;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivityDraft;
use App\Shared\Domain\Event\DomainEventInterface;
use App\Shared\Domain\Exception\InvalidInputException;

/**
 * Una plantilla de día ("Día de oficina"): agregado dueño de sus actividades, que se cambian editándola entera. El id y
 * el dueño no cambian nunca.
 *
 * Los días donde está aplicada son otro agregado (PlannedDay) con su propia copia de las actividades. La plantilla no
 * los conoce: al editarla o borrarla anota un evento, y los días se actualizan después.
 *
 * El nombre único entre las plantillas de un dueño abarca más de una, así que lo garantiza la base.
 */
final class DayTemplate {
    /** @param list<DomainEventInterface> $domainEvents */
    private function __construct(
        private readonly DayTemplateId $id,
        private readonly OwnerId $ownerId,
        private DayTemplateName $name,
        private TemplateActivities $activities,
        private array $domainEvents = [],
    ){}

    /**
     * El id lo genera quien llama (el caso de uso). Sin evento: una plantilla nueva no está en ningún día.
     *
     * @param list<ActivityDetails> $activities
     * @throws InvalidInputException si no son de 1 a 50
     */
    public static function create(DayTemplateId $id, OwnerId $ownerId, DayTemplateName $name, array $activities) : self {
        return new self($id, $ownerId, $name, TemplateActivities::create($activities));
    }

    public static function reconstitute(DayTemplateId $id, OwnerId $ownerId, DayTemplateName $name, TemplateActivities $activities) : self {
        return new self($id, $ownerId, $name, $activities);
    }

    /**
     * Sustituye el nombre y la lista entera. Anota el evento aunque no cambie nada: si la actualización de los días
     * falló, guardar otra vez la plantilla es la forma de repetirla.
     *
     * @param list<TemplateActivityDraft> $activities
     * @param PlanDate $today qué día es para la persona: los anteriores no se tocan
     * @throws InvalidInputException si no son de 1 a 50, o un id no es de esta plantilla o se repite
     */
    public function update(DayTemplateName $name, array $activities, PlanDate $today) : void {
        // Primero lo que puede fallar: si la lista no vale, la plantilla se queda como estaba.
        $this->activities = $this->activities->edited($activities);
        $this->name = $name;
        $this->domainEvents[] = DayTemplateUpdated::create($this->ownerId, $this->id, $today);
    }

    /** Anota que se borra. Quitarla de la base es cosa del repositorio. */
    public function delete(PlanDate $today) : void {
        $this->domainEvents[] = DayTemplateDeleted::create($this->ownerId, $this->id, $today);
    }

    /** @return list<DomainEventInterface> */
    public function pullDomainEvents() : array {
        $events = $this->domainEvents;
        $this->domainEvents = [];
        return $events;
    }

    public function id() : DayTemplateId { return $this->id; }
    public function ownerId() : OwnerId { return $this->ownerId; }
    public function name() : DayTemplateName { return $this->name; }
    public function activities() : TemplateActivities { return $this->activities; }
}
