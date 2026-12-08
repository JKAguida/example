<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\DeleteExerciseRequestDTO;
use App\Training\Application\UseCase\DeleteExercise;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\Exception\ExerciseInUseException;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Infrastructure\Controllers\DeleteExerciseController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /training/exercises/delete con el `id` en el cuerpo. */
#[CoversClass(DeleteExerciseController::class)]
#[UsesClass(DeleteExercise::class)]
#[UsesClass(DeleteExerciseRequestDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(ExerciseNotFoundException::class)]
#[UsesClass(ExerciseInUseException::class)]
#[UsesClass(Routine::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(UUIDv7::class)]
final class DeleteExerciseControllerTest extends ExerciseControllersTestCase
{
    #[Test]
    public function it_deletes_the_exercise_and_answers_200(): void
    {
        $id = $this->store(self::ANA, 'Press');

        $this->runController($this->controllerFor(self::ANA, ['id' => $id]));

        self::assertNull($this->stored(self::ANA, $id));
        self::assertSame(200, http_response_code());
        self::assertSame(['status' => 'success', 'code' => null, 'msg' => 'Ejercicio eliminado.', 'data' => null, 'metadata' => null], $this->sentJson());
    }

    #[Test]
    public function without_the_id_the_payload_is_incomplete(): void
    {
        $error = $this->failureOfController($this->controllerFor(self::ANA, null));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['id']], $error->context());
        $this->assertNothingWasSent();
    }

    /** El IDOR: el id de Ana con la sesión de Beto sube como "no encontrado" y el ejercicio sigue. */
    #[Test]
    public function the_exercise_of_another_user_goes_up_as_not_found(): void
    {
        $id = $this->store(self::ANA, 'Press');

        $error = $this->failureOfController($this->controllerFor(self::BETO, ['id' => $id]));

        self::assertInstanceOf(ExerciseNotFoundException::class, $error);
        self::assertNotNull($this->stored(self::ANA, $id));
        $this->assertNothingWasSent();
    }

    /** Un ejercicio en alguna rutina sube como "en uso", con los nombres; el handler los pone en `data`. */
    #[Test]
    public function an_exercise_in_a_routine_goes_up_as_in_use(): void
    {
        $id = $this->store(self::ANA, 'Press');
        $this->routines->save(Routine::create(
            RoutineId::generate(),
            OwnerId::fromString(self::ANA),
            RoutineName::create('Torso'),
            RoutineEntries::create([new RoutineEntry(ExerciseId::fromString($id), Sets::create(3), RepRange::create(8, 12), null)]),
        ));

        $error = $this->failureOfController($this->controllerFor(self::ANA, ['id' => $id]));

        self::assertInstanceOf(ExerciseInUseException::class, $error);
        self::assertSame(['routines' => ['Torso']], $error->context());
        self::assertNotNull($this->stored(self::ANA, $id));
        $this->assertNothingWasSent();
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): DeleteExerciseController
    {
        return new DeleteExerciseController(
            new DeleteExercise($this->exercises, $this->routines, $this->transaction),
            self::requestOf($owner, 'POST', '/training/exercises/delete', $body),
        );
    }
}
