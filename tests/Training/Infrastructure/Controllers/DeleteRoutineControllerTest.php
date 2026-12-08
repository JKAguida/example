<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\DeleteRoutineRequestDTO;
use App\Training\Application\UseCase\DeleteRoutine;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Infrastructure\Controllers\DeleteRoutineController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /training/routines/delete con el `id` en el cuerpo. */
#[CoversClass(DeleteRoutineController::class)]
#[UsesClass(DeleteRoutine::class)]
#[UsesClass(DeleteRoutineRequestDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(RoutineNotFoundException::class)]
#[UsesClass(Routine::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(UUIDv7::class)]
final class DeleteRoutineControllerTest extends RoutineControllersTestCase
{
    #[Test]
    public function it_deletes_the_routine_and_answers_200(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);

        $this->runController($this->controllerFor(self::ANA, ['id' => $torso]));

        self::assertNull($this->stored(self::ANA, $torso));
        self::assertSame(200, http_response_code());
        self::assertSame(['status' => 'success', 'code' => null, 'msg' => 'Rutina eliminada.', 'data' => null, 'metadata' => null], $this->sentJson());
    }

    #[Test]
    public function without_the_id_the_payload_is_incomplete_and_an_id_that_is_not_text_is_client_input(): void
    {
        $missing = $this->failureOfController($this->controllerFor(self::ANA, null));
        $notText = $this->failureOfController($this->controllerFor(self::ANA, ['id' => ['x']]));

        self::assertInstanceOf(IncompletePayloadException::class, $missing);
        self::assertSame(['missingFields' => ['id']], $missing->context());
        self::assertInstanceOf(InvalidInputException::class, $notText);
        $this->assertNothingWasSent();
    }

    #[Test]
    public function the_routine_of_another_user_goes_up_as_not_found(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);

        $error = $this->failureOfController($this->controllerFor(self::BETO, ['id' => $torso]));

        self::assertInstanceOf(RoutineNotFoundException::class, $error);
        self::assertNotNull($this->stored(self::ANA, $torso));
        $this->assertNothingWasSent();
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): DeleteRoutineController
    {
        return new DeleteRoutineController(
            new DeleteRoutine($this->routines, $this->transaction),
            self::requestOf($owner, 'POST', '/training/routines/delete', $body),
        );
    }
}
