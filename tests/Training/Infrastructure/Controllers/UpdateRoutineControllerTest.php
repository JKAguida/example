<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\RoutineEntryRequestDTO;
use App\Training\Application\DTO\RoutineEntryResponseDTO;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Application\DTO\UpdateRoutineRequestDTO;
use App\Training\Application\Service\RoutineEntriesOfOwner;
use App\Training\Application\UseCase\UpdateRoutine;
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
use App\Training\Domain\ValueObject\VideoUrl;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Infrastructure\Controllers\RoutineEntriesJson;
use App\Training\Infrastructure\Controllers\RoutineJson;
use App\Training\Infrastructure\Controllers\UpdateRoutineController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /training/routines/update con `{id, name, entries}`: la rutina entera. */
#[CoversClass(UpdateRoutineController::class)]
#[UsesClass(RoutineJson::class)]
#[UsesClass(RoutineEntriesJson::class)]
#[UsesClass(UpdateRoutine::class)]
#[UsesClass(RoutineEntriesOfOwner::class)]
#[UsesClass(UpdateRoutineRequestDTO::class)]
#[UsesClass(RoutineEntryRequestDTO::class)]
#[UsesClass(RoutineResponseDTO::class)]
#[UsesClass(RoutineEntryResponseDTO::class)]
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
#[UsesClass(VideoUrl::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(Weight::class)]
#[UsesClass(UUIDv7::class)]
final class UpdateRoutineControllerTest extends RoutineControllersTestCase
{
    #[Test]
    public function it_replaces_the_routine_and_answers_200_with_it(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $dominadas = $this->storeExercise(self::ANA, 'Dominadas');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);

        $this->runController($this->controllerFor(self::ANA, ['id' => $torso, 'name' => 'Espalda', 'entries' => [self::entry($dominadas, 5, 3, 5, 10.25)]]));

        self::assertSame(200, http_response_code());
        $json = $this->sentJson();
        self::assertSame('Rutina actualizada.', $json['msg']);
        self::assertSame(['routine' => [
            'id' => $torso,
            'name' => 'Espalda',
            'entries' => [['exercise' => ['id' => $dominadas, 'name' => 'Dominadas', 'videoUrl' => null, 'unilateral' => false], 'sets' => 5, 'repsMin' => 3, 'repsMax' => 5, 'weightKg' => 10.25]],
        ]], $json['data']);
        self::assertSame('Espalda', $this->stored(self::ANA, $torso)?->name()->value());
    }

    #[Test]
    public function without_the_id_the_payload_is_incomplete(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');

        $error = $this->failureOfController($this->controllerFor(self::ANA, ['name' => 'Torso', 'entries' => [self::entry($press)]]));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['id']], $error->context());
        $this->assertNothingWasSent();
    }

    #[Test]
    public function a_weight_as_text_is_client_input(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);

        $error = $this->failureOfController($this->controllerFor(self::ANA, ['id' => $torso, 'name' => 'Torso', 'entries' => [['weightKg' => '20'] + self::entry($press)]]));

        self::assertInstanceOf(InvalidInputException::class, $error);
        $this->assertNothingWasSent();
    }

    /** El IDOR: el id de Ana con la sesión de Beto sube como "no encontrada" y la rutina no cambia. */
    #[Test]
    public function the_routine_of_another_user_goes_up_as_not_found(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);
        $remo = $this->storeExercise(self::BETO, 'Remo');

        $error = $this->failureOfController($this->controllerFor(self::BETO, ['id' => $torso, 'name' => 'Robada', 'entries' => [self::entry($remo)]]));

        self::assertInstanceOf(RoutineNotFoundException::class, $error);
        self::assertSame('Torso', $this->stored(self::ANA, $torso)?->name()->value());
        $this->assertNothingWasSent();
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): UpdateRoutineController
    {
        return new UpdateRoutineController(
            new UpdateRoutine($this->routines, $this->entriesOfOwner(), $this->transaction),
            self::requestOf($owner, 'POST', '/training/routines/update', $body),
        );
    }
}
