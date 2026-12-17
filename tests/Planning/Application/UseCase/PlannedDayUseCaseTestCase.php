<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Support\Planning\PlansDays;

/** Lo que comparten los tests de los casos de uso de la semana y de las actividades de un día. */
abstract class PlannedDayUseCaseTestCase extends TestCase
{
    use CatchesWhatIsThrown;
    use PlansDays;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const UNKNOWN = '019aff3e-7c3d-7e4f-8a51-0000000000a9';
    protected const DAY = '2026-12-16';

    protected TransactionManagerSpy $transaction;

    protected function setUp(): void
    {
        $this->withoutAnythingPlanned();
        $this->transaction = new TransactionManagerSpy();
    }

    /** @return list<string> */
    protected static function titles(PlannedDayResponseDTO $day): array
    {
        return array_map(static fn(PlannedActivityResponseDTO $a) => $a->title(), $day->activities());
    }
}
