<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Persistence;

use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\ApplyTemplateToDayRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\RemoveTemplateFromDayRequestDTO;
use App\Planning\Application\UseCase\ApplyTemplateToDay;
use App\Planning\Application\UseCase\RemoveTemplateFromDay;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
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
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * Aplicar y quitar, con MySQL de verdad, mientras otra petición marca como hecha una actividad de ese día justo antes de
 * que se bloquee. Los fakes no pueden verlo: depende de qué lee la transacción después del primer bloqueo.
 */
#[CoversClass(ApplyTemplateToDay::class)]
#[CoversClass(RemoveTemplateFromDay::class)]
#[UsesClass(PlannedDayResponseDTO::class)]
#[UsesClass(PlannedActivityResponseDTO::class)]
#[UsesClass(AppliedTemplateResponseDTO::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(PlannedDay::class)]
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
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(ApplyTemplateToDayRequestDTO::class)]
#[UsesClass(RemoveTemplateFromDayRequestDTO::class)]
#[UsesClass(DayTemplateRepository::class)]
#[UsesClass(PlannedDayRepository::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(MigrationDirectory::class)]
#[UsesClass(MigrationFile::class)]
#[UsesClass(MySqlConnection::class)]
#[UsesClass(TransactionManager::class)]
final class ApplyTemplateWhileTheDayChangesTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const DAY = '2026-12-16';

    private PDO $pdo;
    private PDO $outside;
    private DayTemplate $template;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::withEmptyTables();
        $this->outside = TestDatabase::secondConnection();
        Rows::user($this->pdo, self::ANA, 'ana@example.com');
        $this->template = DayTemplate::create(DayTemplateId::generate(), OwnerId::fromString(self::ANA), DayTemplateName::create('Oficina'), [
            new ActivityDetails(ActivityTitle::create('Comer'), null, null, ActivityColor::Red),
            new ActivityDetails(ActivityTitle::create('Trabajar'), null, null, ActivityColor::Green),
        ]);
        (new DayTemplateRepository($this->pdo))->save($this->template);
        $days = new PlannedDayRepository($this->pdo);
        $day = $days->findForUpdate(OwnerId::fromString(self::ANA), PlanDate::create(self::DAY));
        $day->applyTemplate($this->template);
        $days->save($day);
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    #[Test]
    public function applying_again_keeps_what_was_marked_as_done_meanwhile(): void
    {
        $useCase = new ApplyTemplateToDay($this->daysChangedBeforeTheLock(), new DayTemplateRepository($this->pdo), new TransactionManager($this->pdo));

        $useCase->execute(new ApplyTemplateToDayRequestDTO(self::ANA, self::DAY, $this->template->id()->value()));

        self::assertSame(['Comer ✓', 'Trabajar'], $this->stored());
    }

    #[Test]
    public function removing_keeps_what_was_marked_as_done_meanwhile(): void
    {
        $useCase = new RemoveTemplateFromDay($this->daysChangedBeforeTheLock(), new DayTemplateRepository($this->pdo), new TransactionManager($this->pdo));

        $useCase->execute(new RemoveTemplateFromDayRequestDTO(self::ANA, self::DAY, $this->template->id()->value()));

        self::assertSame(['Comer ✓'], $this->stored());
    }

    /** El repositorio real, pero justo antes de bloquear el día otra conexión marca "Comer" y lo confirma. */
    private function daysChangedBeforeTheLock(): PlannedDayRepositoryInterface
    {
        return new class (new PlannedDayRepository($this->pdo), $this->markComerFromOutside(...)) implements PlannedDayRepositoryInterface {
            public function __construct(private readonly PlannedDayRepository $days, private readonly Closure $before)
            {
            }

            public function findForUpdate(OwnerId $ownerId, PlanDate $date): PlannedDay
            {
                ($this->before)();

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
                $this->days->save($day);
            }
        };
    }

    private function markComerFromOutside(): void
    {
        $days = new PlannedDayRepository($this->outside);
        $this->outside->beginTransaction();
        $day = $days->findForUpdate(OwnerId::fromString(self::ANA), PlanDate::create(self::DAY));
        $day->markActivity($day->activities()[0]->id(), true);
        $days->save($day);
        $this->outside->commit();
    }

    /** @return list<string> */
    private function stored(): array
    {
        $date = PlanDate::create(self::DAY);
        $days = (new PlannedDayRepository($this->outside))->findBetween(OwnerId::fromString(self::ANA), $date, $date);

        return array_map(
            static fn(PlannedActivity $a) => $a->details()->title()->value() . ($a->isDone() ? ' ✓' : ''),
            $days[0]->activities(),
        );
    }
}
