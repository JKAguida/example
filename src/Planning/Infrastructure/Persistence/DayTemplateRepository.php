<?php

namespace App\Planning\Infrastructure\Persistence;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use PDO;
use PDOException;

/**
 * @phpstan-type TemplateRow array{templateId:string,ownerId:string,name:string}
 * @phpstan-type ActivityRow array{activityId:string,templateId:string,title:string,notes:?string,startTime:?string,endTime:?string,color:string}
 */
final class DayTemplateRepository implements DayTemplateRepositoryInterface {
    private const ACTIVITY_COLUMNS = "a.activityId, a.templateId, a.title, a.notes, a.startTime, a.endTime, a.color";

    public function __construct(private readonly PDO $pdo){}

    public function findByIdAndOwnerForUpdate(DayTemplateId $id, OwnerId $ownerId):?DayTemplate {
        $stmt = $this->pdo->prepare(
            "SELECT templateId, ownerId, name FROM planning_day_templates WHERE templateId = :templateId AND ownerId = :ownerId FOR UPDATE"
        );
        $stmt->execute(["templateId"=>$id->value(), "ownerId"=>$ownerId->value()]);
        /** @var TemplateRow|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;

        // Sin FOR UPDATE a propósito: bloquearía también los huecos del índice entre esta plantilla y la vecina, que
        // puede ser de otra persona. Basta con el bloqueo de arriba, porque nadie cambia las actividades sin tenerlo.
        // Se leen ya las últimas: MySQL fija lo que ve una transacción en su primera lectura sin bloqueo, que es esta.
        $activities = $this->pdo->prepare(
            "SELECT " . self::ACTIVITY_COLUMNS . " FROM planning_template_activities a WHERE a.templateId = :templateId"
        );
        $activities->execute(["templateId"=>$id->value()]);
        /** @var list<ActivityRow> $activityRows */
        $activityRows = $activities->fetchAll(PDO::FETCH_ASSOC);

        return self::reconstitute($row, $activityRows);
    }

    public function findAllByOwner(OwnerId $ownerId):array {
        $stmt = $this->pdo->prepare(
            "SELECT templateId, ownerId, name FROM planning_day_templates WHERE ownerId = :ownerId ORDER BY name, templateId"
        );
        $stmt->execute(["ownerId"=>$ownerId->value()]);
        /** @var list<TemplateRow> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Todas las actividades del dueño en una consulta, agrupadas después por plantilla.
        $activities = $this->pdo->prepare(
            "SELECT " . self::ACTIVITY_COLUMNS . " FROM planning_template_activities a
             JOIN planning_day_templates t ON t.templateId = a.templateId
             WHERE t.ownerId = :ownerId"
        );
        $activities->execute(["ownerId"=>$ownerId->value()]);
        $byTemplate = [];
        /** @var ActivityRow $activity */
        foreach ($activities->fetchAll(PDO::FETCH_ASSOC) as $activity) {
            $byTemplate[$activity['templateId']][] = $activity;
        }

        return array_map(static fn(array $row) => self::reconstitute($row, $byTemplate[$row['templateId']] ?? []), $rows);
    }

    public function findNamesByOwner(OwnerId $ownerId):array {
        $stmt = $this->pdo->prepare("SELECT templateId, name FROM planning_day_templates WHERE ownerId = :ownerId");
        $stmt->execute(["ownerId"=>$ownerId->value()]);
        /** @var array<string,string> $names */
        $names = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        return array_map(DayTemplateName::fromString(...), $names);
    }

    public function save(DayTemplate $template):void {
        $templateId = $template->id()->value();
        // Crear o actualizar lo decide el id; el dueño de una plantilla guardada no cambia.
        if ($this->exists($template->id())) {
            $this->writeName("UPDATE planning_day_templates SET name = :name WHERE templateId = :templateId", [
                "templateId"=>$templateId, "name"=>$template->name()->value(),
            ]);
        } else {
            $this->writeName("INSERT INTO planning_day_templates (templateId, ownerId, name) VALUES (:templateId, :ownerId, :name)", [
                "templateId"=>$templateId, "ownerId"=>$template->ownerId()->value(), "name"=>$template->name()->value(),
            ]);
        }
        $this->saveActivities($templateId, $template->activities());
    }

    public function delete(DayTemplate $template):void {
        // Las actividades se van por la cascada. También por dueño: defensa en profundidad.
        $stmt = $this->pdo->prepare("DELETE FROM planning_day_templates WHERE templateId = :templateId AND ownerId = :ownerId");
        $stmt->execute(["templateId"=>$template->id()->value(), "ownerId"=>$template->ownerId()->value()]);
    }

    /**
     * Fila a fila, por su clave primaria. Borrarlas todas por templateId y volver a insertarlas sería más corto, pero ese
     * DELETE bloquea los huecos del índice hasta la plantilla vecina, y dos ediciones a la vez de plantillas distintas
     * podían acabar en deadlock (error 1213, o sea un 500; comprobado en MySQL el 2026-12-16).
     */
    private function saveActivities(string $templateId, TemplateActivities $activities):void {
        $stored = $this->storedActivityIds($templateId);
        $insert = $this->pdo->prepare(
            "INSERT INTO planning_template_activities (activityId, templateId, title, notes, startTime, endTime, color)
             VALUES (:activityId, :templateId, :title, :notes, :startTime, :endTime, :color)"
        );
        $update = $this->pdo->prepare(
            "UPDATE planning_template_activities
             SET title = :title, notes = :notes, startTime = :startTime, endTime = :endTime, color = :color
             WHERE activityId = :activityId AND templateId = :templateId"
        );
        $kept = [];
        foreach ($activities->all() as $activity) {
            $id = $activity->id()->value();
            $kept[] = $id;
            (in_array($id, $stored, true) ? $update : $insert)->execute([
                "activityId"=>$id,
                "templateId"=>$templateId,
                "title"=>$activity->details()->title()->value(),
                "notes"=>$activity->details()->notes()?->value(),
                "startTime"=>$activity->details()->timeSlot()?->start(),
                "endTime"=>$activity->details()->timeSlot()?->end(),
                "color"=>$activity->details()->color()->value,
            ]);
        }

        $delete = $this->pdo->prepare("DELETE FROM planning_template_activities WHERE activityId = :activityId AND templateId = :templateId");
        foreach (array_diff($stored, $kept) as $id) {
            $delete->execute(["activityId"=>$id, "templateId"=>$templateId]);
        }
    }

    /** @return list<string> */
    private function storedActivityIds(string $templateId):array {
        $stmt = $this->pdo->prepare("SELECT activityId FROM planning_template_activities WHERE templateId = :templateId");
        $stmt->execute(["templateId"=>$templateId]);
        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    /** @param array<string,string> $params */
    private function writeName(string $sql, array $params):void {
        try {
            $this->pdo->prepare($sql)->execute($params);
        } catch (PDOException $e) {
            if (!(($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'UQK_planning_day_templates_owner_name'))) throw $e;
            // No se encadena la de PDO: su mensaje copia el nombre, que lo escribió el usuario.
            throw new DayTemplateNameAlreadyExistsException(
                "Ya hay una plantilla del usuario con ese nombre (índice UQK_planning_day_templates_owner_name)"
            );
        }
    }

    private function exists(DayTemplateId $id):bool {
        $stmt = $this->pdo->prepare("SELECT 1 FROM planning_day_templates WHERE templateId = :templateId");
        $stmt->execute(["templateId"=>$id->value()]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param TemplateRow $row
     * @param list<ActivityRow> $activityRows en cualquier orden: lo pone TemplateActivities
     */
    private static function reconstitute(array $row, array $activityRows):DayTemplate {
        return DayTemplate::reconstitute(
            DayTemplateId::fromString($row['templateId']),
            OwnerId::fromString($row['ownerId']),
            DayTemplateName::fromString($row['name']),
            TemplateActivities::fromStored(array_map(static fn(array $a) => new TemplateActivity(
                TemplateActivityId::fromString($a['activityId']),
                new ActivityDetails(
                    ActivityTitle::fromString($a['title']),
                    $a['notes'] === null ? null : ActivityNotes::fromString($a['notes']),
                    TimeSlot::fromStored($a['startTime'], $a['endTime']),
                    ActivityColor::fromString($a['color']),
                ),
            ), $activityRows)),
        );
    }
}
