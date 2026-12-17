<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Persistence;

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
use App\Planning\Infrastructure\Persistence\DayTemplateRepository;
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
use Tests\Contracts\Planning\Domain\Repository\DayTemplateRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de las plantillas, contra la base de tests. Hereda el contrato (que pasa también el fake) y
 * añade lo que solo hace MySQL: qué queda en cada columna, las cascadas, qué índice dispara el nombre repetido, las
 * filas que no cumplen las reglas y dos peticiones a la vez.
 */
#[CoversClass(DayTemplateRepository::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(DayTemplateNameAlreadyExistsException::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(MySqlConnection::class)]
#[UsesClass(MigrationDirectory::class)]
#[UsesClass(MigrationFile::class)]
final class DayTemplateRepositoryTest extends DayTemplateRepositoryContractTestCase
{
    private const ACT_5 = '019aff3e-7c3d-7e4f-8a51-000000000005';

    private PDO $pdo;

    protected function createRepository(): DayTemplateRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new DayTemplateRepository($this->pdo);
    }

    protected function registerOwner(string $ownerId): void
    {
        Rows::user($this->pdo, $ownerId, $ownerId . '@example.com');
    }

    /** "00:00" de fin es una hora, no "sin hora": no puede acabar en NULL. */
    #[Test]
    public function the_times_are_stored_as_they_are_and_without_time_both_are_null(): void
    {
        $this->templates->save(DayTemplate::reconstitute(
            DayTemplateId::fromString(self::OFICINA),
            OwnerId::fromString(self::ANA),
            DayTemplateName::create('Oficina'),
            TemplateActivities::fromStored([
                new TemplateActivity(TemplateActivityId::fromString(self::ACT_1), new ActivityDetails(ActivityTitle::create('Cenar'), null, TimeSlot::create('21:30', '00:00'), ActivityColor::Orange)),
                new TemplateActivity(TemplateActivityId::fromString(self::ACT_2), new ActivityDetails(ActivityTitle::create('Comprar pan'), null, null, ActivityColor::Gray)),
            ]),
        ));

        self::assertSame(
            [
                ['activityId' => self::ACT_1, 'templateId' => self::OFICINA, 'startTime' => '21:30:00', 'endTime' => '00:00:00', 'color' => 'orange'],
                ['activityId' => self::ACT_2, 'templateId' => self::OFICINA, 'startTime' => null, 'endTime' => null, 'color' => 'gray'],
            ],
            Rows::read($this->pdo, 'SELECT activityId, templateId, startTime, endTime, color FROM planning_template_activities ORDER BY activityId'),
        );
    }

    /** Cada color del enum de PHP está también en el ENUM de la columna. */
    #[Test]
    public function every_color_of_the_palette_can_be_stored(): void
    {
        foreach (ActivityColor::cases() as $color) {
            $template = DayTemplate::create(DayTemplateId::generate(), OwnerId::fromString(self::ANA), DayTemplateName::create($color->value), [
                new ActivityDetails(ActivityTitle::create('Pintar'), null, null, $color),
            ]);
            $this->templates->save($template);

            self::assertSame($color, $this->find($template->id()->value(), self::ANA)?->activities()->all()[0]->details()->color());
        }
    }

    #[Test]
    public function a_repeated_name_is_stopped_by_the_unique_key_without_touching_the_activities(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));
        $this->templates->save(self::template(self::CASA, self::ANA, 'Casa', [self::ACT_2 => 'Limpiar', self::ACT_3 => 'Leer']));

        $thrown = $this->catchFrom(fn() => $this->templates->save(self::template(self::CASA, self::ANA, 'oficina', [self::ACT_2 => 'Nada'])));

        self::assertInstanceOf(DayTemplateNameAlreadyExistsException::class, $thrown);
        self::assertStringContainsString('UQK_planning_day_templates_owner_name', $thrown->getMessage());
        self::assertNull($thrown->getPrevious(), 'el mensaje de PDO copia el nombre: no tiene que llegar al log');
        $casa = $this->find(self::CASA, self::ANA);
        self::assertNotNull($casa);
        self::assertSame([self::ACT_3 => 'Leer', self::ACT_2 => 'Limpiar'], self::titles($casa));
    }

    /** Solo el índice (dueño, nombre) es "nombre repetido": un 1062 de otro índice sigue siendo un error de la base. */
    #[Test]
    public function a_duplicate_on_another_unique_key_is_not_a_repeated_name(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));
        $this->pdo->exec('ALTER TABLE planning_day_templates ADD CONSTRAINT UQK_test_name_only UNIQUE KEY (name)');

        try {
            $thrown = $this->catchFrom(fn() => $this->templates->save(self::template(self::DE_BETO, self::BETO, 'Oficina', [self::ACT_2 => 'Pasear'])));
        } finally {
            $this->pdo->exec('ALTER TABLE planning_day_templates DROP INDEX UQK_test_name_only');
        }

        self::assertInstanceOf(PDOException::class, $thrown);
        self::assertSame(1062, $thrown->errorInfo[1] ?? null);
    }

    /** La entidad ya rechaza un id ajeno; si algo se lo saltara, la actividad de la otra plantilla no cambia. */
    #[Test]
    public function an_activity_of_another_template_is_never_overwritten(): void
    {
        $this->templates->save(self::template(self::DE_BETO, self::BETO, 'Campo', [self::ACT_1 => 'Pasear']));

        $thrown = $this->catchFrom(fn() => $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Robada'])));

        self::assertInstanceOf(PDOException::class, $thrown);
        $campo = $this->find(self::DE_BETO, self::BETO);
        self::assertNotNull($campo);
        self::assertSame([self::ACT_1 => 'Pasear'], self::titles($campo));
    }

    #[Test]
    public function deleting_a_template_or_the_account_deletes_the_activities(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar', self::ACT_2 => 'Comer']));
        $this->templates->save(self::template(self::CASA, self::ANA, 'Casa', [self::ACT_3 => 'Limpiar']));
        $this->templates->save(self::template(self::DE_BETO, self::BETO, 'Campo', [self::ACT_4 => 'Pasear']));

        $this->templates->delete(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));
        self::assertSame(2, Rows::count($this->pdo, 'planning_template_activities'));

        Rows::write($this->pdo, 'DELETE FROM users WHERE userId = :id', ['id' => self::ANA]);
        self::assertSame(1, Rows::count($this->pdo, 'planning_day_templates'));
        self::assertSame(1, Rows::count($this->pdo, 'planning_template_activities'));
    }

    #[Test]
    #[DataProvider('corruptedRows')]
    public function a_stored_template_that_breaks_the_rules_is_corrupted_data(string $sql): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));
        $this->pdo->exec($sql);

        self::assertInstanceOf(CorruptedPersistedDataException::class, $this->catchFrom(fn() => $this->find(self::OFICINA, self::ANA)));
        self::assertInstanceOf(CorruptedPersistedDataException::class, $this->catchFrom(fn() => $this->templates->findAllByOwner(OwnerId::fromString(self::ANA))));
    }

    /** @return array<string, array{string}> */
    public static function corruptedRows(): array
    {
        return [
            'sin actividades'     => ['DELETE FROM planning_template_activities'],
            'nombre vacío'        => ["UPDATE planning_day_templates SET name = ''"],
            'título vacío'        => ["UPDATE planning_template_activities SET title = ''"],
            'notas vacías'        => ["UPDATE planning_template_activities SET notes = ''"],
            'solo inicio'         => ["UPDATE planning_template_activities SET startTime = '09:00'"],
            'inicio y fin iguales' => ["UPDATE planning_template_activities SET startTime = '09:00', endTime = '09:00'"],
        ];
    }

    /**
     * Dos peticiones a la vez sobre la misma plantilla: la segunda espera y lee lo que dejó la primera, también las
     * actividades, que se leen en otra consulta.
     */
    #[Test]
    public function a_second_process_that_asks_for_the_same_template_waits_and_reads_the_new_version(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));

        $read = $this->whatAnotherProcessReadsAfter(fn() => $this->templates->save(
            self::template(self::OFICINA, self::ANA, 'Oficina (verano)', [self::ACT_1 => 'Trabajar menos', self::ACT_2 => 'Nadar']),
        ));

        self::assertSame(['name' => 'Oficina (verano)', 'titles' => ['Nadar', 'Trabajar menos']], $read);
    }

    /** Sin el bloqueo, quien la edita la habría leído antes de borrarse y al guardarla la volvería a crear. */
    #[Test]
    public function a_second_process_that_asks_for_a_template_being_deleted_waits_and_does_not_find_it(): void
    {
        $template = self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']);
        $this->templates->save($template);

        self::assertSame(['name' => null], $this->whatAnotherProcessReadsAfter(fn() => $this->templates->delete($template)));
    }

    /**
     * Editar una plantilla no hace esperar a quien edita otra, aunque sean vecinas en el índice. Borrar las actividades
     * por templateId y volver a insertarlas sí lo hacía, y dos a la vez podían acabar en deadlock.
     */
    #[Test]
    public function editing_a_template_does_not_make_the_one_next_to_it_wait(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));
        $this->templates->save(self::template(self::DE_BETO, self::BETO, 'Campo', [self::ACT_5 => 'Pasear']));
        $second = TestDatabase::secondConnection();
        $others = new DayTemplateRepository($second);

        $this->pdo->beginTransaction();
        $second->beginTransaction();
        try {
            $this->find(self::OFICINA, self::ANA);
            $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_2 => 'Trabajar menos']));

            $thrown = $this->catchFrom(function () use ($others): void {
                $others->findByIdAndOwnerForUpdate(DayTemplateId::fromString(self::DE_BETO), OwnerId::fromString(self::BETO));
                $others->save(self::template(self::DE_BETO, self::BETO, 'Campo', [self::ACT_3 => 'Pasear más']));
            });
        } finally {
            $second->rollBack();
            $this->pdo->rollBack();
        }

        self::assertNull($thrown, 'la segunda conexión esperó un bloqueo de la primera');
    }

    /**
     * Bloquea la plantilla, lanza un proceso que la pide, espera a verlo parado, hace el cambio y lo confirma.
     *
     * @return array<mixed> lo que leyó el otro proceso
     */
    private function whatAnotherProcessReadsAfter(callable $change): array
    {
        $this->pdo->beginTransaction();
        $process = null;
        try {
            self::assertNotNull($this->find(self::OFICINA, self::ANA));
            $env = getenv();
            $env['DB_TEST_NAME'] = TestDatabase::nameInUse();
            $process = proc_open(
                [PHP_BINARY, dirname(__DIR__, 3) . '/Support/Database/fixtures/find-template-for-update.php', self::OFICINA, self::ANA],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                null,
                $env,
            );
            self::assertIsResource($process, 'no se pudo lanzar el proceso hijo');
            self::waitUntilTheOtherProcessIsWaiting();
            $change();
        } finally {
            $this->pdo->commit();
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        $decoded = json_decode($output, true);
        self::assertIsArray($decoded, 'el proceso hijo no respondió JSON: ' . $output);

        return $decoded;
    }

    /** Espera (hasta 5 s) a ver al hijo parado en su SELECT … FOR UPDATE: así se sabe que le llegó el bloqueo. */
    private static function waitUntilTheOtherProcessIsWaiting(): void
    {
        $observer = TestDatabase::secondConnection();
        $deadline = microtime(true) + 5;
        do {
            $waiting = Rows::read($observer, "SELECT ID FROM information_schema.PROCESSLIST WHERE INFO LIKE 'SELECT templateId%FOR UPDATE'");
            if ($waiting !== []) {
                return;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);

        self::fail('El proceso hijo no llegó a esperar el bloqueo en 5 segundos');
    }
}
