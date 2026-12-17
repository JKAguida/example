<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Domain\ValueObject\UserTimeZone;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\GetTrainingStatsRequestDTO;
use App\Training\Application\DTO\TrainingStatsResponseDTO;
use App\Training\Application\UseCase\GetTrainingStats;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\TrainingStats;
use App\Training\Domain\ValueObject\TrainingWeek;
use App\Training\Domain\ValueObject\WeeklyStreak;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Infrastructure\Controllers\GetTrainingStatsController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * GET /training/stats?timeZone=…: las estadísticas del usuario de la sesión. La zona horaria va en la URL porque un
 * GET no lleva cuerpo; no es un id ni un dato que haya que esconder del registro del servidor.
 */
#[CoversClass(GetTrainingStatsController::class)]
#[UsesClass(GetTrainingStats::class)]
#[UsesClass(GetTrainingStatsRequestDTO::class)]
#[UsesClass(TrainingStatsResponseDTO::class)]
#[UsesClass(TrainingStats::class)]
#[UsesClass(TrainingWeek::class)]
#[UsesClass(UserTimeZone::class)]
#[UsesClass(WeeklyStreak::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(UUIDv7::class)]
final class GetTrainingStatsControllerTest extends WorkoutControllersTestCase
{
    /** Dos semanas seguidas de enero de 2025, lejos de cualquier "ahora": no cuentan en esta semana ni en la media. */
    #[Test]
    public function it_answers_200_with_the_stats_of_the_session_user(): void
    {
        $this->store(self::ANA, '2025-01-06 10:00:00', '2025-01-06 11:00:00');
        $this->store(self::ANA, '2025-01-14 10:00:00', '2025-01-14 10:30:00');
        $this->store(self::BETO, '2025-01-20 10:00:00', '2025-01-20 11:00:00');

        $this->runController($this->controllerFor(self::ANA, ['timeZone' => 'America/Mexico_City']));

        self::assertSame(200, http_response_code());
        self::assertSame([
            'status' => 'success',
            'code' => null,
            'msg' => 'Se han calculado las estadísticas.',
            'data' => ['stats' => [
                'timeZone' => 'America/Mexico_City',
                'totalWorkouts' => 2,
                'workoutsThisWeek' => 0,
                'weeklyAverage' => 0,
                'averageDurationSeconds' => 45 * 60,
                'setsDone' => 0,
                'setsPlanned' => 0,
                'currentStreakWeeks' => 0,
                'bestStreakWeeks' => 2,
            ]],
            'metadata' => null,
        ], $this->sentJson());
    }

    #[Test]
    public function without_workouts_the_average_duration_is_null(): void
    {
        $this->runController($this->controllerFor(self::ANA, ['timeZone' => 'UTC']));

        self::assertNull($this->sentJson()['data']['stats']['averageDurationSeconds']);
        self::assertSame(0, $this->sentJson()['data']['stats']['totalWorkouts']);
    }

    #[Test]
    public function without_the_time_zone_the_payload_is_incomplete(): void
    {
        $thrown = $this->failureOfController($this->controllerFor(self::ANA, []));

        self::assertInstanceOf(IncompletePayloadException::class, $thrown);
        $this->assertNothingWasSent();
    }

    /** @param array<string, mixed> $query */
    #[Test]
    #[DataProvider('wrongZones')]
    public function a_time_zone_that_is_not_one_is_invalid_input(array $query): void
    {
        $thrown = $this->failureOfController($this->controllerFor(self::ANA, $query));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        $this->assertNothingWasSent();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function wrongZones(): array
    {
        return [
            'no existe'                      => [['timeZone' => 'Mars/Olympus']],
            'una lista (?timeZone[]=UTC)'    => [['timeZone' => ['UTC']]],
        ];
    }

    private function store(string $owner, string $start, string $end): void
    {
        $this->workouts->save(Workout::reconstitute(
            WorkoutId::generate(), OwnerId::fromString($owner), null, RoutineName::create('Torso'), WorkoutPeriod::fromStored($start, $end), [],
        ));
    }

    /** @param array<string, mixed> $query */
    private function controllerFor(string $owner, array $query): GetTrainingStatsController
    {
        $request = Request::reconstitute('GET', '/training/stats', null, $query, '203.0.113.7', 'Bearer access-token', 'Firefox');
        $request->setUserId($owner);

        return new GetTrainingStatsController(new GetTrainingStats($this->workouts), $request);
    }
}
