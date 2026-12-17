<?php

namespace App\Planning\Domain\Entity;
use App\Planning\Domain\Exception\PlannedActivityNotFoundException;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityOrigin;
use App\Planning\Domain\ValueObject\AppliedTemplate;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;

/**
 * Un día planificado de una persona. Su identidad es el dueño y la fecha: no tiene un id propio.
 *
 * Guarda una copia de las actividades de cada plantilla aplicada, no una referencia: así se pueden retocar ese día sin
 * cambiar la plantilla. Tres reglas valen para todo lo que sigue:
 * - Lo hecho no se borra ni se cambia por algo que pase en una plantilla.
 * - Retocar a mano una actividad de una plantilla separa a esa plantilla, y solo a ella, en este día.
 * - Las actividades sueltas y las de otras plantillas no se tocan.
 */
final class PlannedDay {
    /**
     * Se comprueba al añadir una actividad y al aplicar una plantilla, no al propagar un cambio: editar una plantilla no
     * puede fallar por lo lleno que esté un día. Por eso un día guardado puede tener más.
     */
    public const MAX_ACTIVITIES = 100;

    /**
     * @param list<AppliedTemplate> $templates
     * @param list<PlannedActivity> $activities
     */
    private function __construct(
        private readonly OwnerId $ownerId,
        private readonly PlanDate $date,
        private array $templates,
        private array $activities,
    ){}

    /** Un día en el que todavía no hay nada. */
    public static function create(OwnerId $ownerId, PlanDate $date) : self {
        return new self($ownerId, $date, [], []);
    }

    /**
     * @param list<AppliedTemplate> $templates en cualquier orden
     * @param list<PlannedActivity> $activities en cualquier orden
     * @throws CorruptedPersistedDataException si algo se repite, o una actividad viene de una plantilla sin aplicar
     */
    public static function reconstitute(OwnerId $ownerId, PlanDate $date, array $templates, array $activities) : self {
        $applied = [];
        foreach ($templates as $template) {
            $id = $template->templateId()->value();
            if (isset($applied[$id])) throw new CorruptedPersistedDataException("Un día guardado tiene la misma plantilla dos veces");
            $applied[$id] = true;
        }
        $ids = $origins = [];
        foreach ($activities as $activity) {
            $id = $activity->id()->value();
            if (isset($ids[$id])) throw new CorruptedPersistedDataException("Un día guardado tiene la misma actividad dos veces");
            $ids[$id] = true;

            $origin = $activity->origin();
            if ($origin === null) continue;
            if (!isset($applied[$origin->templateId()->value()])) {
                throw new CorruptedPersistedDataException("Un día guardado tiene una actividad de una plantilla que no está aplicada");
            }
            $copied = $origin->templateActivityId()->value();
            if (isset($origins[$copied])) throw new CorruptedPersistedDataException("Un día guardado tiene dos copias de la misma actividad de una plantilla");
            $origins[$copied] = true;
        }
        return new self($ownerId, $date, self::sortedTemplates($templates), self::sortedActivities($activities));
    }

    // ---- Plantillas ----

    /**
     * Copia al día las actividades de la plantilla. Si ya estaba, la deja como es ahora la plantilla: cambia las
     * pendientes, conserva las hechas y deja de estar retocada.
     *
     * @throws InvalidInputException si el día pasa de 100 actividades; entonces no cambia nada
     */
    public function applyTemplate(DayTemplate $template) : void {
        $activities = $this->withCurrentActivitiesOf($template);
        self::ensureFits($activities);
        $this->activities = $activities;
        $this->setTemplate(new AppliedTemplate($template->id(), false));
    }

    /**
     * Borra sus actividades pendientes; las hechas se quedan como sueltas. Quitar una que no está no hace nada: el día ya
     * está como se pide (por ejemplo, la quitó otra pestaña).
     */
    public function removeTemplate(DayTemplateId $templateId) : void {
        $activities = [];
        foreach ($this->activities as $activity) {
            if (!$activity->comesFrom($templateId)) $activities[] = $activity;
            elseif ($activity->isDone()) $activities[] = $activity->detached();
        }
        $this->activities = $activities;
        $this->templates = array_values(array_filter(
            $this->templates,
            static fn(AppliedTemplate $t) => !$t->templateId()->equals($templateId),
        ));
    }

    /** La plantilla se editó: si aquí está aplicada y sin retocar, sus actividades pendientes pasan a ser las de ahora. */
    public function syncWithTemplate(DayTemplate $template) : void {
        if ($this->follows($template->id())) $this->activities = $this->withCurrentActivitiesOf($template);
    }

    /** La plantilla se borró: si aquí estaba sin retocar, se quita. Un día retocado conserva todo lo que tenía. */
    public function clearDeletedTemplate(DayTemplateId $templateId) : void {
        if ($this->follows($templateId)) $this->removeTemplate($templateId);
    }

    // ---- Actividades ----

    /** @throws InvalidInputException si el día ya tiene 100 actividades */
    public function addActivity(ActivityDetails $details) : void {
        $activities = [...$this->activities, new PlannedActivity(PlannedActivityId::generate(), $details, false, null)];
        self::ensureFits($activities);
        $this->activities = self::sortedActivities($activities);
    }

    /**
     * Si vino de una plantilla, la separa en este día. Sigue hecha o pendiente, como estaba.
     *
     * @throws PlannedActivityNotFoundException
     */
    public function editActivity(PlannedActivityId $id, ActivityDetails $details) : void {
        $activity = $this->activity($id);
        $this->replace($activity->withDetails($details));
        $this->separateFromOriginOf($activity);
    }

    /**
     * Si vino de una plantilla, la separa en este día: si no, el siguiente cambio de la plantilla la volvería a traer.
     *
     * @throws PlannedActivityNotFoundException
     */
    public function deleteActivity(PlannedActivityId $id) : void {
        $activity = $this->activity($id);
        $this->activities = array_values(array_filter($this->activities, static fn(PlannedActivity $a) => !$a->id()->equals($id)));
        $this->separateFromOriginOf($activity);
    }

    /**
     * Marcarla o desmarcarla no separa la plantilla: es seguir el plan, no cambiarlo.
     *
     * @throws PlannedActivityNotFoundException
     */
    public function markActivity(PlannedActivityId $id, bool $done) : void {
        $this->replace($this->activity($id)->withDone($done));
    }

    // ---- Por dentro ----

    /**
     * Cómo queda el día con las actividades que tiene ahora la plantilla:
     * - las hechas se quedan como están, y la suya de la plantilla no se añade otra vez;
     * - una pendiente que sigue en la plantilla toma sus datos y conserva su id, para que una página abierta antes del
     *   cambio todavía pueda marcarla;
     * - las pendientes que ya no están en la plantilla se van, y las nuevas entran.
     *
     * @return list<PlannedActivity>
     */
    private function withCurrentActivitiesOf(DayTemplate $template) : array {
        $result = $done = $pendingIds = [];
        foreach ($this->activities as $activity) {
            $origin = $activity->origin();
            if ($origin === null || !$activity->comesFrom($template->id())) {
                $result[] = $activity;
            } elseif ($activity->isDone()) {
                $result[] = $activity;
                $done[$origin->templateActivityId()->value()] = true;
            } else {
                $pendingIds[$origin->templateActivityId()->value()] = $activity->id();
            }
        }
        foreach ($template->activities()->all() as $current) {
            $key = $current->id()->value();
            if (isset($done[$key])) continue;
            $result[] = new PlannedActivity(
                $pendingIds[$key] ?? PlannedActivityId::generate(),
                $current->details(),
                false,
                new ActivityOrigin($template->id(), $current->id()),
            );
        }
        return self::sortedActivities($result);
    }

    /** Si la plantilla está aplicada y sin retocar: entonces le llegan sus cambios. */
    private function follows(DayTemplateId $templateId) : bool {
        foreach ($this->templates as $template) {
            if ($template->templateId()->equals($templateId)) return !$template->isCustomized();
        }
        return false;
    }

    private function separateFromOriginOf(PlannedActivity $activity) : void {
        $origin = $activity->origin();
        if ($origin !== null) $this->setTemplate(new AppliedTemplate($origin->templateId(), true));
    }

    /** La añade, o sustituye a la que había con el mismo id. */
    private function setTemplate(AppliedTemplate $template) : void {
        $others = array_filter($this->templates, static fn(AppliedTemplate $t) => !$t->templateId()->equals($template->templateId()));
        $this->templates = self::sortedTemplates([...array_values($others), $template]);
    }

    /** @throws PlannedActivityNotFoundException */
    private function activity(PlannedActivityId $id) : PlannedActivity {
        foreach ($this->activities as $activity) {
            if ($activity->id()->equals($id)) return $activity;
        }
        throw new PlannedActivityNotFoundException();
    }

    private function replace(PlannedActivity $changed) : void {
        $this->activities = self::sortedActivities(array_map(
            static fn(PlannedActivity $a) => $a->id()->equals($changed->id()) ? $changed : $a,
            $this->activities,
        ));
    }

    /** @param list<PlannedActivity> $activities */
    private static function ensureFits(array $activities) : void {
        if (count($activities) > self::MAX_ACTIVITIES) {
            throw new InvalidInputException("Un día lleva como máximo " . self::MAX_ACTIVITIES . " actividades");
        }
    }

    /**
     * @param list<PlannedActivity> $activities
     * @return list<PlannedActivity>
     */
    private static function sortedActivities(array $activities) : array {
        usort($activities, static fn(PlannedActivity $a, PlannedActivity $b) =>
            $a->details()->compareTo($b->details()) ?: strcmp($a->id()->value(), $b->id()->value()));
        return $activities;
    }

    /**
     * Sin un orden propio que guardar, siempre el mismo: por id, que es el orden en que se crearon las plantillas.
     *
     * @param list<AppliedTemplate> $templates
     * @return list<AppliedTemplate>
     */
    private static function sortedTemplates(array $templates) : array {
        usort($templates, static fn(AppliedTemplate $a, AppliedTemplate $b) => strcmp($a->templateId()->value(), $b->templateId()->value()));
        return $templates;
    }

    public function ownerId() : OwnerId { return $this->ownerId; }
    public function date() : PlanDate { return $this->date; }
    /** @return list<AppliedTemplate> */
    public function templates() : array { return $this->templates; }
    /** @return list<PlannedActivity> primero las que no tienen hora; después, por inicio */
    public function activities() : array { return $this->activities; }
}
