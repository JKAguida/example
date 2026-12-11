<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Application\UseCase\ListExercises;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use App\Training\Infrastructure\Controllers\ExerciseJson;
use App\Training\Infrastructure\Controllers\ListExercisesController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** GET /training/exercises: "mis ejercicios", los del usuario del access token. */
#[CoversClass(ListExercisesController::class)]
#[CoversClass(ExerciseJson::class)]
#[UsesClass(ListExercises::class)]
#[UsesClass(ExerciseResponseDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(ExerciseNotes::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(UUIDv7::class)]
final class ListExercisesControllerTest extends ExerciseControllersTestCase
{
    #[Test]
    public function it_answers_200_with_the_exercises_of_the_session_user_only(): void
    {
        $dominadas = $this->store(self::ANA, 'Dominadas', "Agarre prono\nSin balanceo", 'https://example.com/d.gif');
        $press = $this->store(self::ANA, 'Press', unilateral: true);
        $this->store(self::BETO, 'Curl');

        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame(
            [
                'status' => 'success',
                'code' => null,
                'msg' => 'Se han recuperado los ejercicios.',
                'data' => ['exercises' => [
                    ['id' => $dominadas, 'name' => 'Dominadas', 'notes' => "Agarre prono\nSin balanceo", 'videoUrl' => 'https://example.com/d.gif', 'unilateral' => false],
                    ['id' => $press, 'name' => 'Press', 'notes' => null, 'videoUrl' => null, 'unilateral' => true],
                ]],
                'metadata' => null,
            ],
            $this->sentJson(),
        );
    }

    /** Sin ejercicios, una lista vacía (JSON []), no null: el front la recorre igual. */
    #[Test]
    public function without_exercises_the_list_is_empty(): void
    {
        $this->store(self::BETO, 'Curl');

        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(['exercises' => []], $this->sentJson()['data']);
    }

    private function controllerFor(string $owner): ListExercisesController
    {
        return new ListExercisesController(new ListExercises($this->exercises), self::requestOf($owner, 'GET', '/training/exercises'));
    }
}
