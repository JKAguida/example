<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Application\DTO\UpdateExerciseRequestDTO;
use App\Training\Application\UseCase\UpdateExercise;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use App\Training\Infrastructure\Controllers\ExerciseJson;
use App\Training\Infrastructure\Controllers\UpdateExerciseController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /training/exercises/update con `id` y `name` (obligatorios), `notes` y `videoUrl` (opcionales). */
#[CoversClass(UpdateExerciseController::class)]
#[UsesClass(ExerciseJson::class)]
#[UsesClass(UpdateExercise::class)]
#[UsesClass(UpdateExerciseRequestDTO::class)]
#[UsesClass(ExerciseResponseDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(ExerciseNotFoundException::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(ExerciseNotes::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(UUIDv7::class)]
final class UpdateExerciseControllerTest extends ExerciseControllersTestCase
{
    #[Test]
    public function it_updates_the_exercise_and_answers_200_with_it(): void
    {
        $id = $this->store(self::ANA, 'Press', 'Notas viejas');

        $this->runController($this->controllerFor(self::ANA, ['id' => $id, 'name' => 'Press inclinado', 'videoUrl' => 'https://example.com/p', 'unilateral' => true]));

        $stored = $this->stored(self::ANA, $id);
        self::assertNotNull($stored);
        self::assertSame('Press inclinado', $stored->name()->value());
        self::assertNull($stored->notes(), 'las notas que no vienen se quitan: se manda el ejercicio entero');
        self::assertTrue($stored->isUnilateral());
        self::assertSame(200, http_response_code());
        self::assertSame('Ejercicio actualizado.', $this->sentJson()['msg']);
        self::assertSame(['id' => $id, 'name' => 'Press inclinado', 'notes' => null, 'videoUrl' => 'https://example.com/p', 'unilateral' => true], $this->sentJson()['data']['exercise'] ?? null);
    }

    #[Test]
    public function without_unilateral_the_payload_is_incomplete_and_nothing_changes(): void
    {
        $id = $this->store(self::ANA, 'Zancada', unilateral: true);

        $error = $this->failureOfController($this->controllerFor(self::ANA, ['id' => $id, 'name' => 'Otro']));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['unilateral']], $error->context());
        $stored = $this->stored(self::ANA, $id);
        self::assertNotNull($stored);
        self::assertSame('Zancada', $stored->name()->value());
        self::assertTrue($stored->isUnilateral());
        $this->assertNothingWasSent();
    }

    #[Test]
    public function unilateral_that_is_not_a_boolean_is_client_input(): void
    {
        $id = $this->store(self::ANA, 'Zancada');

        $error = $this->failureOfController($this->controllerFor(self::ANA, ['id' => $id, 'name' => 'Zancada', 'unilateral' => 'false']));

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertFalse($this->stored(self::ANA, $id)?->isUnilateral());
        $this->assertNothingWasSent();
    }

    #[Test]
    public function without_the_id_the_payload_is_incomplete(): void
    {
        $this->store(self::ANA, 'Press');

        $error = $this->failureOfController($this->controllerFor(self::ANA, ['name' => 'Otro', 'unilateral' => false]));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['id']], $error->context());
        $this->assertNothingWasSent();
    }

    #[Test]
    public function an_id_that_is_not_text_is_client_input(): void
    {
        $id = $this->store(self::ANA, 'Press');

        $error = $this->failureOfController($this->controllerFor(self::ANA, ['id' => [$id], 'name' => 'Otro', 'unilateral' => false]));

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame('Press', $this->stored(self::ANA, $id)?->name()->value());
    }

    /** El IDOR: el id de Ana con la sesión de Beto sube como "no encontrado" y nada cambia. */
    #[Test]
    public function the_exercise_of_another_user_goes_up_as_not_found(): void
    {
        $id = $this->store(self::ANA, 'Press');

        $error = $this->failureOfController($this->controllerFor(self::BETO, ['id' => $id, 'name' => 'Robado', 'unilateral' => false]));

        self::assertInstanceOf(ExerciseNotFoundException::class, $error);
        self::assertSame('Press', $this->stored(self::ANA, $id)?->name()->value());
        $this->assertNothingWasSent();
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): UpdateExerciseController
    {
        return new UpdateExerciseController(
            new UpdateExercise($this->exercises, $this->transaction),
            self::requestOf($owner, 'POST', '/training/exercises/update', $body),
        );
    }
}
