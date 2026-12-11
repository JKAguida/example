<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\CreateRoutineRequestDTO;
use App\Training\Application\DTO\RoutineEntryRequestDTO;
use App\Training\Application\DTO\RoutineEntryResponseDTO;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Application\Service\RoutineEntriesOfOwner;
use App\Training\Application\UseCase\CreateRoutine;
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
use App\Training\Domain\ValueObject\Weight;
use App\Training\Infrastructure\Controllers\CreateRoutineController;
use App\Training\Infrastructure\Controllers\RoutineEntriesJson;
use App\Training\Infrastructure\Controllers\RoutineJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /training/routines/create con `{name, entries: [{exerciseId, sets, repsMin, repsMax, weightKg?}]}`. */
#[CoversClass(CreateRoutineController::class)]
#[CoversClass(RoutineJson::class)]
#[UsesClass(RoutineEntriesJson::class)]
#[UsesClass(CreateRoutine::class)]
#[UsesClass(RoutineEntriesOfOwner::class)]
#[UsesClass(CreateRoutineRequestDTO::class)]
#[UsesClass(RoutineEntryRequestDTO::class)]
#[UsesClass(RoutineResponseDTO::class)]
#[UsesClass(RoutineEntryResponseDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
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
#[UsesClass(Weight::class)]
#[UsesClass(UUIDv7::class)]
final class CreateRoutineControllerTest extends RoutineControllersTestCase
{
    #[Test]
    public function it_creates_the_routine_of_the_session_user_and_answers_201_with_it(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press', 'https://example.com/press.gif');
        $dominadas = $this->storeExercise(self::ANA, 'Dominadas');

        $this->runController($this->controllerFor(self::ANA, ['name' => 'Torso', 'entries' => [
            self::entry($press, 4, 8, 12, 22.5),
            ['exerciseId' => $dominadas, 'sets' => 3, 'repsMin' => 5, 'repsMax' => 5],
        ]]));

        self::assertSame(201, http_response_code());
        $json = $this->sentJson();
        self::assertSame(['status' => 'success', 'code' => null, 'msg' => 'Rutina creada.'], array_intersect_key($json, ['status' => 0, 'code' => 0, 'msg' => 0]));
        /** @var array{routine: array{id: string}} $data */
        $data = $json['data'];
        self::assertSame([
            'id' => $data['routine']['id'],
            'name' => 'Torso',
            'entries' => [
                ['exercise' => ['id' => $press, 'name' => 'Press', 'videoUrl' => 'https://example.com/press.gif', 'unilateral' => false], 'sets' => 4, 'repsMin' => 8, 'repsMax' => 12, 'weightKg' => 22.5],
                ['exercise' => ['id' => $dominadas, 'name' => 'Dominadas', 'videoUrl' => null, 'unilateral' => false], 'sets' => 3, 'repsMin' => 5, 'repsMax' => 5, 'weightKg' => null],
            ],
        ], $data['routine']);
        self::assertNotNull($this->stored(self::ANA, $data['routine']['id']));
    }

    #[Test]
    public function without_the_name_or_the_entries_the_payload_is_incomplete(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');

        $noName = $this->failureOfController($this->controllerFor(self::ANA, ['entries' => [self::entry($press)]]));
        $noEntries = $this->failureOfController($this->controllerFor(self::ANA, ['name' => 'Torso']));

        self::assertInstanceOf(IncompletePayloadException::class, $noName);
        self::assertSame(['missingFields' => ['name']], $noName->context());
        self::assertInstanceOf(IncompletePayloadException::class, $noEntries);
        self::assertSame(['missingFields' => ['entries']], $noEntries->context());
        $this->assertNothingWasSent();
    }

    /** Los números como texto, una entrada que no es un objeto o una lista que no es una lista: 400. */
    #[Test]
    public function entries_with_the_wrong_shape_are_client_input_and_nothing_is_saved(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');

        $asText = $this->failureOfController($this->controllerFor(self::ANA, ['name' => 'Torso', 'entries' => [['sets' => '3'] + self::entry($press)]]));
        $notAList = $this->failureOfController($this->controllerFor(self::ANA, ['name' => 'Torso', 'entries' => self::entry($press)]));

        self::assertInstanceOf(InvalidInputException::class, $asText);
        self::assertInstanceOf(InvalidInputException::class, $notAList);
        self::assertSame(0, $this->routines->count());
        $this->assertNothingWasSent();
    }

    /** El dueño sale de la sesión: un `ownerId` en el cuerpo no cuenta. */
    #[Test]
    public function the_owner_comes_from_the_session_and_not_from_the_body(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');

        $this->runController($this->controllerFor(self::ANA, ['name' => 'Torso', 'ownerId' => self::BETO, 'entries' => [self::entry($press)]]));

        self::assertSame([], $this->routines->findAllByOwner(OwnerId::fromString(self::BETO)));
        self::assertCount(1, $this->routines->findAllByOwner(OwnerId::fromString(self::ANA)));
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): CreateRoutineController
    {
        return new CreateRoutineController(
            new CreateRoutine($this->routines, $this->entriesOfOwner(), $this->transaction),
            self::requestOf($owner, 'POST', '/training/routines/create', $body),
        );
    }
}
