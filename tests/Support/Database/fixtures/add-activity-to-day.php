<?php

declare(strict_types=1);

// Proceso hijo de PlannedDayRepositoryTest: la "otra petición" que añade una actividad al mismo día mientras el test lo
// tiene bloqueado. Recibe el dueño, la fecha y el título; la base, en DB_TEST_NAME. Escribe {"found": títulos que había
// al leer el día} o {"threw": clase, "message": ...} si falla.

use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Infrastructure\Persistence\PlannedDayRepository;
use Tests\Support\Database\TestDatabase;

require dirname(__DIR__, 4) . '/vendor/autoload.php';
date_default_timezone_set('UTC');

try {
    $pdo = TestDatabase::connectionForAChildProcess();
    // Que espere el bloqueo lo que haga falta en el test, no los 50 segundos de MySQL.
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 10');
    $days = new PlannedDayRepository($pdo);
    $pdo->beginTransaction();
    $day = $days->findForUpdate(OwnerId::fromString($argv[1]), PlanDate::create($argv[2]));
    $found = array_map(static fn(PlannedActivity $a) => $a->details()->title()->value(), $day->activities());
    $day->addActivity(new ActivityDetails(ActivityTitle::create($argv[3]), null, null, ActivityColor::Blue));
    $days->save($day);
    $pdo->commit();
    echo json_encode(['found' => $found]);
} catch (Throwable $e) {
    echo json_encode(['threw' => $e::class, 'message' => $e->getMessage()]);
}
