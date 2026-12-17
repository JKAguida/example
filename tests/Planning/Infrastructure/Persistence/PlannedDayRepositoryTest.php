<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Persistence;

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
use App\Planning\Infrastructure\Persistence\PlannedDayRepository;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Infrastructure\Persistence\Migration\MigrationDirectory;
use App\Shared\Infrastructure\Persistence\Migration\MigrationFile;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Planning\Domain\Repository\PlannedDayRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de los días, contra la base de tests. Hereda el contrato (que pasa también el fake) y añade lo
 * que solo hace MySQL: qué queda en cada columna, las cascadas, las filas que no cumplen las reglas y dos peticiones a la
 * vez.
 */
#[CoversClass(PlannedDayRepository::class)]
#[UsesClass(PlannedDay::class)]
#[UsesClass(PlannedActivity::class)]
#[UsesClass(PlannedActivityId::class)]
#[UsesClass(AppliedTemplate::class)]
#[UsesClass(ActivityOrigin::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(PlanDate::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(MySqlConnection::class)]
#[UsesClass(MigrationDirectory::class)]
#[UsesClass(MigrationFile::class)]
final class PlannedDayRepositoryTest extends PlannedDayRepositoryContractTestCase
{
    private PDO $pdo;

    protected function createRepository(): PlannedDayRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new PlannedDayRepository($this->pdo);
    }

    protected function registerOwner(string $ownerId): void
    {
        Rows::user($this->pdo, $ownerId, $ownerId . '@example.com');
    }

    /** Cada color del enum de PHP está también en el ENUM de la columna. */
    #[Test]
    public function every_color_of_the_palette_can_be_stored(): void
    {
        $day = $this->find(self::ANA);
        foreach (ActivityColor::cases() as $color) {
            $day->addActivity(new ActivityDetails(ActivityTitle::create($color->value), null, null, $color));
        }
        $this->days->save($day);

        $found = $this->find(self::ANA)->activities();
        self::assertCount(count(ActivityColor::cases()), $found);
        foreach ($found as $activity) {
            self::assertSame($activity->details()->title()->value(), $activity->details()->color()->value);
        }
    }

    /** Los ids los genera la app; si algo mandara el de una actividad ajena, la otra no cambia. */
    #[Test]
    public function an_activity_of_another_day_is_never_overwritten(): void
    {
        $this->days->save(self::day(self::BETO, self::DAY, [], [self::loose(1, 'De Beto')]));

        $thrown = $this->catchFrom(fn() => $this->days->save(self::day(self::ANA, self::DAY, [], [self::loose(1, 'Robada')])));

        self::assertInstanceOf(PDOException::class, $thrown);
        self::assertSame(['De Beto'], self::titles($this->find(self::BETO)));
    }

    #[Test]
    public function deleting_the_account_deletes_its_days(): void
    {
        $this->days->save(self::day(self::ANA, self::DAY, [self::OFFICE => false], [self::loose(1, 'De Ana')]));
        $this->days->save(self::day(self::BETO, self::DAY, [self::GYM => false], [self::loose(2, 'De Beto')]));

        Rows::write($this->pdo, 'DELETE FROM users WHERE userId = :id', ['id' => self::ANA]);

        foreach (['planning_days', 'planning_applied_templates', 'planning_activities'] as $table) {
            self::assertSame([['ownerId' => self::BETO]], Rows::read($this->pdo, "SELECT ownerId FROM $table"), $table);
        }
    }

    #[Test]
    #[DataProvider('corruptedRows')]
    public function a_stored_day_that_breaks_the_rules_is_corrupted_data(string $sql): void
    {
        $this->days->save(self::day(self::ANA, self::DAY, [self::OFFICE => false], [
            new PlannedActivity(self::plannedId(1), new ActivityDetails(ActivityTitle::create('Trabajar'), null, null, ActivityColor::Red), false, self::origin(self::OFFICE, self::WORK)),
        ]));
        $this->pdo->exec($sql);

        self::assertInstanceOf(CorruptedPersistedDataException::class, $this->catchFrom(fn() => $this->find(self::ANA)));
        self::assertInstanceOf(CorruptedPersistedDataException::class, $this->catchFrom(fn() => $this->between(self::ANA, self::DAY, self::DAY)));
    }

    /** @return array<string, array{string}> */
    public static function corruptedRows(): array
    {
        return [
            'la plantilla no está aplicada'  => ['DELETE FROM planning_applied_templates'],
            'origen sin la plantilla'        => ['UPDATE planning_activities SET templateId = NULL'],
            'origen sin la actividad'        => ['UPDATE planning_activities SET templateActivityId = NULL'],
            'título vacío'                   => ["UPDATE planning_activities SET title = ''"],
            'solo inicio'                    => ["UPDATE planning_activities SET startTime = '09:00'"],
        ];
    }

    // ---- Dos peticiones a la vez ----

    /** Cada una añade una actividad: la segunda espera, lee la de la primera y quedan las dos. */
    #[Test]
    #[DataProvider('whatTheDayHadBefore')]
    public function two_processes_that_change_the_same_day_keep_both_changes(bool $alreadyPlanned): void
    {
        if ($alreadyPlanned) {
            $this->days->save(self::day(self::ANA, self::DAY, [], [self::loose(1, 'Antes')]));
        }
        $before = $alreadyPlanned ? ['Antes'] : [];

        $this->pdo->beginTransaction();
        try {
            $day = $this->find(self::ANA);
            [$process, $output] = self::anotherProcessAdds('Del otro proceso');
            self::waitUntilTheOtherProcessIsWaiting();
            $day->addActivity(new ActivityDetails(ActivityTitle::create('De este'), null, null, ActivityColor::Red));
            $this->days->save($day);
        } finally {
            $this->pdo->commit();
        }
        $answer = json_decode((string) stream_get_contents($output), true);
        proc_close($process);

        self::assertSame(['found' => [...$before, 'De este']], $answer);
        self::assertSame([...$before, 'De este', 'Del otro proceso'], self::titles($this->find(self::ANA)));
    }

    /** @return array<string, array{bool}> */
    public static function whatTheDayHadBefore(): array
    {
        return ['un día que ya tenía algo' => [true], 'un día que estrenan las dos' => [false]];
    }

    /** Ni el día siguiente de la misma persona ni el de otra esperan, aunque sus filas sean vecinas en los índices. */
    #[Test]
    #[DataProvider('neighbourDays')]
    public function changing_a_day_does_not_make_another_one_wait(string $owner, string $date, bool $alreadyPlanned): void
    {
        if ($alreadyPlanned) {
            $this->days->save(self::day(self::ANA, self::DAY, [self::OFFICE => false], [self::loose(1, 'Una')]));
            $this->days->save(self::day($owner, $date, [self::OFFICE => false], [self::loose(2, 'Otra')]));
        }
        $second = TestDatabase::secondConnection();
        $second->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $others = new PlannedDayRepository($second);

        $this->pdo->beginTransaction();
        $second->beginTransaction();
        try {
            $this->days->save(self::day(self::ANA, self::DAY, [self::GYM => false], [self::loose(3, 'Una nueva')]));

            $thrown = $this->catchFrom(function () use ($others, $owner, $date): void {
                $others->findForUpdate(OwnerId::fromString($owner), PlanDate::create($date));
                $others->save(self::day($owner, $date, [self::GYM => false], [self::loose(4, 'Otra nueva')]));
            });
        } finally {
            $second->rollBack();
            $this->pdo->rollBack();
        }

        self::assertNull($thrown, 'la segunda conexión esperó un bloqueo de la primera');
    }

    /** @return array<string, array{string, string, bool}> */
    public static function neighbourDays(): array
    {
        return [
            'el día siguiente, con algo'    => [self::ANA, '2026-12-17', true],
            'el día siguiente, sin estrenar' => [self::ANA, '2026-12-17', false],
            'otra persona, con algo'        => [self::BETO, self::DAY, true],
            'otra persona, sin estrenar'    => [self::BETO, self::DAY, false],
        ];
    }

    /** @return array{resource, resource} el proceso y su salida */
    private static function anotherProcessAdds(string $title): array
    {
        $env = getenv();
        $env['DB_TEST_NAME'] = TestDatabase::nameInUse();
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 3) . '/Support/Database/fixtures/add-activity-to-day.php', self::ANA, self::DAY, $title],
            [1 => ['pipe', 'w']],
            $pipes,
            null,
            $env,
        );
        self::assertIsResource($process, 'no se pudo lanzar el proceso hijo');

        return [$process, $pipes[1]];
    }

    /** Espera (hasta 5 s) a ver al hijo parado al pedir el día: así se sabe que le llegó el bloqueo. */
    private static function waitUntilTheOtherProcessIsWaiting(): void
    {
        $observer = TestDatabase::secondConnection();
        $deadline = microtime(true) + 5;
        do {
            $waiting = Rows::read($observer, "SELECT ID FROM information_schema.PROCESSLIST WHERE INFO LIKE 'INSERT INTO planning_days%'");
            if ($waiting !== []) {
                return;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);

        self::fail('El proceso hijo no llegó a esperar el bloqueo en 5 segundos');
    }
}
