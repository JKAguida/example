<?php

declare(strict_types=1);

// Proceso hijo de DayTemplateRepositoryTest: la "otra petición" que pide la misma plantilla mientras el test la tiene
// bloqueada. Recibe el id de la plantilla y el del dueño; la base, en DB_TEST_NAME. Escribe {"name", "titles"} con lo
// que leyó, {"name": null} si ya no está, o {"threw": clase, "message": ...} si falla.

use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Infrastructure\Persistence\DayTemplateRepository;
use Tests\Support\Database\TestDatabase;

require dirname(__DIR__, 4) . '/vendor/autoload.php';
date_default_timezone_set('UTC');

try {
    $pdo = TestDatabase::connectionForAChildProcess();
    // Que espere el bloqueo lo que haga falta en el test, no los 50 segundos de MySQL.
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 10');
    $pdo->beginTransaction();
    $template = (new DayTemplateRepository($pdo))->findByIdAndOwnerForUpdate(DayTemplateId::fromString($argv[1]), OwnerId::fromString($argv[2]));
    $pdo->commit();
    echo json_encode($template === null ? ['name' => null] : [
        'name' => $template->name()->value(),
        'titles' => array_map(static fn(TemplateActivity $a) => $a->details()->title()->value(), $template->activities()->all()),
    ]);
} catch (Throwable $e) {
    echo json_encode(['threw' => $e::class, 'message' => $e->getMessage()]);
}
