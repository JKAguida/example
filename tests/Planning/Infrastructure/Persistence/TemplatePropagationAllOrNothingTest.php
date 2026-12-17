<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Persistence;

use App\Planning\Application\DTO\ClearDeletedTemplateFromDaysRequestDTO;
use App\Planning\Application\DTO\SyncDaysWithTemplateRequestDTO;
use App\Planning\Application\UseCase\ClearDeletedTemplateFromDays;
use App\Planning\Application\UseCase\SyncDaysWithTemplate;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Events\DayTemplateDeleted;
use App\Planning\Domain\Events\DayTemplateUpdated;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityOrigin;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\AppliedTemplate;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityDraft;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Planning\Infrastructure\Persistence\DayTemplateRepository;
use App\Planning\Infrastructure\Persistence\PlannedDayRepository;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Infrastructure\Persistence\Migration\MigrationDirectory;
use App\Shared\Infrastructure\Persistence\Migration\MigrationFile;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use App\Shared\Infrastructure\Persistence\TransactionManager;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * Con MySQL de verdad: si falla al guardar el segundo día, el primero tampoco cambia, y repetir lo deja todo al día. Es lo
 * que pasa cuando falla el listener: la plantilla ya está guardada y la petición responde 500.
 */
#[CoversClass(SyncDaysWithTemplate::class)]
#[CoversClass(ClearDeletedTemplateFromDays::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(PlannedDay::class)]
#[UsesClass(DayTemplateUpdated::class)]
#[UsesClass(DayTemplateDeleted::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(ActivityOrigin::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(AppliedTemplate::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(PlanDate::class)]
#[UsesClass(PlannedActivity::class)]
#[UsesClass(PlannedActivityId::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityDraft::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(SyncDaysWithTemplateRequestDTO::class)]
#[UsesClass(ClearDeletedTemplateFromDaysRequestDTO::class)]
#[UsesClass(DayTemplateRepository::class)]
#[UsesClass(PlannedDayRepository::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(MigrationDirectory::class)]
#[UsesClass(MigrationFile::class)]
#[UsesClass(MySqlConnection::class)]
#[UsesClass(TransactionManager::class)]
final class TemplatePropagationAllOrNothingTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const DATES = ['2026-12-16', '2026-12-17', '2026-12-18'];

    private PDO $pdo;
    private DayTemplate $template;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::withEmptyTables();
        Rows::user($this->pdo, self::ANA, 'ana@example.com');
        $this->template = DayTemplate::create(DayTemplateId::generate(), OwnerId::fromString(self::ANA), DayTemplateName::create('Oficina'), [
            new ActivityDetails(ActivityTitle::create('Trabajar'), null, null, ActivityColor::Green),
        ]);
        (new DayTemplateRepository($this->pdo))->save($this->template);
        $days = new PlannedDayRepository($this->pdo);
        foreach (self::DATES as $date) {
            $day = $days->findForUpdate(OwnerId::fromString(self::ANA), PlanDate::create($date));
            $day->applyTemplate($this->template);
            $days->save($day);
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    #[Test]
    public function a_failed_sync_changes_no_day_and_repeating_it_updates_them_all(): void
    {
        $this->template->update(DayTemplateName::create('Oficina'), [
            new TemplateActivityDraft($this->template->activities()->all()[0]->id(), new ActivityDetails(ActivityTitle::create('Teletrabajo'), null, null, ActivityColor::Green)),
        ], PlanDate::create(self::DATES[0]));
        (new DayTemplateRepository($this->pdo))->save($this->template);

        $thrown = $this->catchFrom(fn() => $this->sync($this->failingOnTheSecondSave()));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame([['Trabajar'], ['Trabajar'], ['Trabajar']], $this->stored());

        $this->sync(new PlannedDayRepository($this->pdo));

        self::assertSame([['Teletrabajo'], ['Teletrabajo'], ['Teletrabajo']], $this->stored());
    }

    #[Test]
    public function a_failed_clear_changes_no_day(): void
    {
        (new DayTemplateRepository($this->pdo))->delete($this->template);

        $thrown = $this->catchFrom(fn() => (new ClearDeletedTemplateFromDays($this->failingOnTheSecondSave(), new TransactionManager($this->pdo)))
            ->execute(new ClearDeletedTemplateFromDaysRequestDTO(self::ANA, $this->template->id()->value(), self::DATES[0])));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame([['Trabajar'], ['Trabajar'], ['Trabajar']], $this->stored());
    }

    private function sync(PlannedDayRepositoryInterface $days): void
    {
        (new SyncDaysWithTemplate(new DayTemplateRepository($this->pdo), $days, new TransactionManager($this->pdo)))
            ->execute(new SyncDaysWithTemplateRequestDTO(self::ANA, $this->template->id()->value(), self::DATES[0]));
    }

    private function failingOnTheSecondSave(): PlannedDayRepositoryInterface
    {
        return new class (new PlannedDayRepository($this->pdo)) implements PlannedDayRepositoryInterface {
            private int $saves = 0;

            public function __construct(private readonly PlannedDayRepository $days)
            {
            }

            public function findForUpdate(OwnerId $ownerId, PlanDate $date): PlannedDay
            {
                return $this->days->findForUpdate($ownerId, $date);
            }

            public function findBetween(OwnerId $ownerId, PlanDate $from, PlanDate $to): array
            {
                return $this->days->findBetween($ownerId, $from, $to);
            }

            public function datesUsingTemplateFrom(OwnerId $ownerId, DayTemplateId $templateId, PlanDate $from): array
            {
                return $this->days->datesUsingTemplateFrom($ownerId, $templateId, $from);
            }

            public function save(PlannedDay $day): void
            {
                if (++$this->saves === 2) {
                    throw new RuntimeException('la base se cayó a mitad');
                }
                $this->days->save($day);
            }
        };
    }

    /** @return list<list<string>> las actividades de cada día, vistas desde otra conexión */
    private function stored(): array
    {
        $days = (new PlannedDayRepository(TestDatabase::secondConnection()))
            ->findBetween(OwnerId::fromString(self::ANA), PlanDate::create(self::DATES[0]), PlanDate::create(self::DATES[2]));

        return array_map(static fn(PlannedDay $d) => array_map(static fn(PlannedActivity $a) => $a->details()->title()->value(), $d->activities()), $days);
    }

    private function catchFrom(callable $action): ?\Throwable
    {
        try {
            $action();
        } catch (\Throwable $e) {
            return $e;
        }

        return null;
    }
}
