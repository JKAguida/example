<?php

namespace App\Planning\Infrastructure\Persistence;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityOrigin;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\AppliedTemplate;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use PDO;

/**
 * @phpstan-type TemplateRow array{kind:'template',planDate:string,templateId:string,customized:int}
 * @phpstan-type ActivityRow array{kind:'activity',planDate:string,templateId:?string,activityId:string,title:string,notes:?string,startTime:?string,endTime:?string,color:string,done:int,templateActivityId:?string}
 */
final class PlannedDayRepository implements PlannedDayRepositoryInterface {
    public function __construct(private readonly PDO $pdo){}

    public function findForUpdate(OwnerId $ownerId, PlanDate $date):PlannedDay {
        $this->createOrLock($ownerId, $date);
        return $this->read($ownerId, $date, $date)[0] ?? PlannedDay::create($ownerId, $date);
    }

    public function findBetween(OwnerId $ownerId, PlanDate $from, PlanDate $to):array {
        return $this->read($ownerId, $from, $to);
    }

    public function datesUsingTemplateFrom(OwnerId $ownerId, DayTemplateId $templateId, PlanDate $from):array {
        // Va por el índice (ownerId, templateId, planDate): solo recorre los días de esa plantilla desde esa fecha.
        $stmt = $this->pdo->prepare(
            "SELECT planDate FROM planning_applied_templates
             WHERE ownerId = :ownerId AND templateId = :templateId AND planDate >= :from ORDER BY planDate"
        );
        $stmt->execute(["ownerId"=>$ownerId->value(), "templateId"=>$templateId->value(), "from"=>$from->value()]);
        /** @var list<string> $dates */
        $dates = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return array_map(PlanDate::fromString(...), $dates);
    }

    public function save(PlannedDay $day):void {
        $this->createOrLock($day->ownerId(), $day->date());
        $this->saveTemplates($day);
        $this->saveActivities($day);
    }

    /**
     * Una sola sentencia que deja la fila bloqueada, estuviera o no. Con un SELECT … FOR UPDATE antes, dos peticiones que
     * estrenan el mismo día bloquearían las dos el hueco y al insertar acabarían en deadlock (error 1213, un 500). Con
     * INSERT IGNORE pasaría algo parecido: sobre una fila que ya existe solo toma un bloqueo compartido.
     */
    private function createOrLock(OwnerId $ownerId, PlanDate $date):void {
        $stmt = $this->pdo->prepare(
            "INSERT INTO planning_days (ownerId, planDate) VALUES (:ownerId, :planDate)
             ON DUPLICATE KEY UPDATE planDate = planning_days.planDate"
        );
        $stmt->execute(["ownerId"=>$ownerId->value(), "planDate"=>$date->value()]);
    }

    /**
     * Las plantillas aplicadas y las actividades van en una sola consulta, no en dos: entre una y otra, otra petición
     * podría aplicar o quitar una plantilla, y se leería una actividad de una plantilla que no está.
     *
     * @return list<PlannedDay>
     */
    private function read(OwnerId $ownerId, PlanDate $from, PlanDate $to):array {
        $stmt = $this->pdo->prepare(
            "SELECT 'template' AS kind, planDate, templateId, customized, NULL AS activityId, NULL AS title, NULL AS notes,
                    NULL AS startTime, NULL AS endTime, NULL AS color, NULL AS done, NULL AS templateActivityId
             FROM planning_applied_templates WHERE ownerId = ? AND planDate BETWEEN ? AND ?
             UNION ALL
             SELECT 'activity', planDate, templateId, NULL, activityId, title, notes, startTime, endTime, color, done, templateActivityId
             FROM planning_activities WHERE ownerId = ? AND planDate BETWEEN ? AND ?"
        );
        $range = [$ownerId->value(), $from->value(), $to->value()];
        $stmt->execute([...$range, ...$range]);

        $templates = $activities = [];
        /** @var TemplateRow|ActivityRow $row */
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['kind'] === 'template') $templates[$row['planDate']][] = self::appliedTemplate($row);
            else $activities[$row['planDate']][] = self::activity($row);
        }

        $dates = array_keys($templates + $activities);
        sort($dates);
        return array_map(static fn(string $date) => PlannedDay::reconstitute(
            $ownerId,
            PlanDate::fromString($date),
            $templates[$date] ?? [],
            $activities[$date] ?? [],
        ), $dates);
    }

    /** Fila a fila y por su clave primaria, como las actividades de una plantilla: ver DayTemplateRepository. */
    private function saveTemplates(PlannedDay $day):void {
        $key = ["ownerId"=>$day->ownerId()->value(), "planDate"=>$day->date()->value()];
        $stored = $this->storedIds("SELECT templateId FROM planning_applied_templates WHERE ownerId = :ownerId AND planDate = :planDate", $key);
        $insert = $this->pdo->prepare(
            "INSERT INTO planning_applied_templates (ownerId, planDate, templateId, customized) VALUES (:ownerId, :planDate, :templateId, :customized)"
        );
        $update = $this->pdo->prepare(
            "UPDATE planning_applied_templates SET customized = :customized
             WHERE ownerId = :ownerId AND planDate = :planDate AND templateId = :templateId"
        );
        $kept = [];
        foreach ($day->templates() as $template) {
            $kept[] = $id = $template->templateId()->value();
            (in_array($id, $stored, true) ? $update : $insert)->execute([
                ...$key, "templateId"=>$id, "customized"=>(int) $template->isCustomized(),
            ]);
        }

        $delete = $this->pdo->prepare(
            "DELETE FROM planning_applied_templates WHERE ownerId = :ownerId AND planDate = :planDate AND templateId = :templateId"
        );
        foreach (array_diff($stored, $kept) as $id) $delete->execute([...$key, "templateId"=>$id]);
    }

    private function saveActivities(PlannedDay $day):void {
        $key = ["ownerId"=>$day->ownerId()->value(), "planDate"=>$day->date()->value()];
        $stored = $this->storedIds("SELECT activityId FROM planning_activities WHERE ownerId = :ownerId AND planDate = :planDate", $key);
        $insert = $this->pdo->prepare(
            "INSERT INTO planning_activities
                (activityId, ownerId, planDate, title, notes, startTime, endTime, color, done, templateId, templateActivityId)
             VALUES (:activityId, :ownerId, :planDate, :title, :notes, :startTime, :endTime, :color, :done, :templateId, :templateActivityId)"
        );
        $update = $this->pdo->prepare(
            "UPDATE planning_activities
             SET title = :title, notes = :notes, startTime = :startTime, endTime = :endTime, color = :color, done = :done,
                 templateId = :templateId, templateActivityId = :templateActivityId
             WHERE activityId = :activityId AND ownerId = :ownerId AND planDate = :planDate"
        );
        $kept = [];
        foreach ($day->activities() as $activity) {
            $kept[] = $id = $activity->id()->value();
            (in_array($id, $stored, true) ? $update : $insert)->execute([
                ...$key,
                "activityId"=>$id,
                "title"=>$activity->details()->title()->value(),
                "notes"=>$activity->details()->notes()?->value(),
                "startTime"=>$activity->details()->timeSlot()?->start(),
                "endTime"=>$activity->details()->timeSlot()?->end(),
                "color"=>$activity->details()->color()->value,
                "done"=>(int) $activity->isDone(),
                "templateId"=>$activity->origin()?->templateId()->value(),
                "templateActivityId"=>$activity->origin()?->templateActivityId()->value(),
            ]);
        }

        $delete = $this->pdo->prepare("DELETE FROM planning_activities WHERE activityId = :activityId AND ownerId = :ownerId AND planDate = :planDate");
        foreach (array_diff($stored, $kept) as $id) $delete->execute([...$key, "activityId"=>$id]);
    }

    /**
     * @param array<string,string> $key
     * @return list<string>
     */
    private function storedIds(string $sql, array $key):array {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($key);
        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    /** @param TemplateRow $row */
    private static function appliedTemplate(array $row):AppliedTemplate {
        return new AppliedTemplate(DayTemplateId::fromString($row['templateId']), (bool) $row['customized']);
    }

    /** @param ActivityRow $row */
    private static function activity(array $row):PlannedActivity {
        return new PlannedActivity(
            PlannedActivityId::fromString($row['activityId']),
            new ActivityDetails(
                ActivityTitle::fromString($row['title']),
                $row['notes'] === null ? null : ActivityNotes::fromString($row['notes']),
                TimeSlot::fromStored($row['startTime'], $row['endTime']),
                ActivityColor::fromString($row['color']),
            ),
            (bool) $row['done'],
            self::origin($row['templateId'], $row['templateActivityId']),
        );
    }

    private static function origin(?string $templateId, ?string $templateActivityId):?ActivityOrigin {
        if ($templateId === null && $templateActivityId === null) return null;
        if ($templateId === null || $templateActivityId === null) {
            throw new CorruptedPersistedDataException("Una actividad guardada tiene solo la mitad de su origen: la plantilla o su actividad");
        }
        return new ActivityOrigin(DayTemplateId::fromString($templateId), TemplateActivityId::fromString($templateActivityId));
    }
}
