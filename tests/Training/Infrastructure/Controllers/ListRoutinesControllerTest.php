<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\RoutineEntryResponseDTO;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Application\UseCase\ListRoutines;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\VideoUrl;
use App\Training\Infrastructure\Controllers\ListRoutinesController;
use App\Training\Infrastructure\Controllers\RoutineJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** GET /training/routines: todas las rutinas del usuario de la sesión, con sus ejercicios. */
#[CoversClass(ListRoutinesController::class)]
#[UsesClass(RoutineJson::class)]
#[UsesClass(ListRoutines::class)]
#[UsesClass(RoutineResponseDTO::class)]
#[UsesClass(RoutineEntryResponseDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(Routine::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(UUIDv7::class)]
final class ListRoutinesControllerTest extends RoutineControllersTestCase
{
    #[Test]
    public function it_answers_200_with_the_routines_of_the_session_user(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press', unilateral: true);
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);
        $this->storeRoutine(self::BETO, 'Espalda', [$this->storeExercise(self::BETO, 'Remo')]);

        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame([
            'status' => 'success',
            'code' => null,
            'msg' => 'Se han recuperado las rutinas.',
            'data' => ['routines' => [[
                'id' => $torso,
                'name' => 'Torso',
                'entries' => [['exercise' => ['id' => $press, 'name' => 'Press', 'videoUrl' => null, 'unilateral' => true], 'sets' => 3, 'repsMin' => 8, 'repsMax' => 12, 'weightKg' => null]],
            ]]],
            'metadata' => null,
        ], $this->sentJson());
    }

    #[Test]
    public function without_routines_the_list_is_empty(): void
    {
        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(['routines' => []], $this->sentJson()['data']);
    }

    private function controllerFor(string $owner): ListRoutinesController
    {
        return new ListRoutinesController(
            new ListRoutines($this->routines, $this->exercises),
            self::requestOf($owner, 'GET', '/training/routines'),
        );
    }
}
