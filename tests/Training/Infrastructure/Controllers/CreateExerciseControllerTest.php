<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\CreateExerciseRequestDTO;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Application\UseCase\CreateExercise;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use App\Training\Infrastructure\Controllers\CreateExerciseController;
use App\Training\Infrastructure\Controllers\ExerciseJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * POST /training/exercises/create con `name` (obligatorio), `notes` y `videoUrl` (opcionales). El dueño es
 * el usuario del access token: un `ownerId` en el cuerpo no se lee.
 */
#[CoversClass(CreateExerciseController::class)]
#[UsesClass(ExerciseJson::class)]
#[UsesClass(CreateExercise::class)]
#[UsesClass(CreateExerciseRequestDTO::class)]
#[UsesClass(ExerciseResponseDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(ExerciseNotes::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(UUIDv7::class)]
final class CreateExerciseControllerTest extends ExerciseControllersTestCase
{
    #[Test]
    public function it_creates_the_exercise_for_the_session_user_and_answers_201_with_it(): void
    {
        $this->runController($this->controllerFor(self::ANA, ['name' => 'Press', 'notes' => 'Bajar lento', 'videoUrl' => 'https://example.com/p', 'unilateral' => false, 'ownerId' => self::BETO]));

        $list = $this->exercises->findAllByOwner(OwnerId::fromString(self::ANA));
        self::assertCount(1, $list);
        self::assertSame([], $this->exercises->findAllByOwner(OwnerId::fromString(self::BETO)), 'el ownerId del cuerpo no se lee');
        self::assertSame(201, http_response_code());
        self::assertSame(
            [
                'status' => 'success',
                'code' => null,
                'msg' => 'Ejercicio creado.',
                'data' => ['exercise' => ['id' => $list[0]->id()->value(), 'name' => 'Press', 'notes' => 'Bajar lento', 'videoUrl' => 'https://example.com/p', 'unilateral' => false]],
                'metadata' => null,
            ],
            $this->sentJson(),
        );
    }

    #[Test]
    public function notes_and_link_may_be_left_out_or_sent_as_null(): void
    {
        $this->runController($this->controllerFor(self::ANA, ['name' => 'Press', 'notes' => null, 'unilateral' => false]));

        self::assertSame(['id' => $this->exercises->findAllByOwner(OwnerId::fromString(self::ANA))[0]->id()->value(), 'name' => 'Press', 'notes' => null, 'videoUrl' => null, 'unilateral' => false], $this->sentJson()['data']['exercise'] ?? null);
    }

    #[Test]
    public function a_unilateral_exercise_is_stored_and_answered_as_unilateral(): void
    {
        $this->runController($this->controllerFor(self::ANA, ['name' => 'Curl a una mano', 'unilateral' => true]));

        self::assertTrue($this->exercises->findAllByOwner(OwnerId::fromString(self::ANA))[0]->isUnilateral());
        self::assertTrue($this->sentJson()['data']['exercise']['unilateral'] ?? null);
    }

    /** @param array<mixed> $body */
    #[Test]
    #[DataProvider('bodiesWithoutUnilateral')]
    public function without_unilateral_the_payload_is_incomplete(array $body): void
    {
        $error = $this->failureOfController($this->controllerFor(self::ANA, $body));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['unilateral']], $error->context());
        self::assertSame(0, $this->exercises->count());
        $this->assertNothingWasSent();
    }

    /** @return array<string, array{array<mixed>}> */
    public static function bodiesWithoutUnilateral(): array
    {
        return [
            'sin el campo' => [['name' => 'Press']],
            'en null'      => [['name' => 'Press', 'unilateral' => null]],
        ];
    }

    /** @param ?array<mixed> $body */
    #[Test]
    #[DataProvider('bodiesWithoutAName')]
    public function without_a_name_the_payload_is_incomplete(?array $body): void
    {
        $error = $this->failureOfController($this->controllerFor(self::ANA, $body));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['name']], $error->context());
        self::assertSame(0, $this->exercises->count());
        $this->assertNothingWasSent();
    }

    /** @return array<string, array{?array<mixed>}> */
    public static function bodiesWithoutAName(): array
    {
        return [
            'sin cuerpo'       => [null],
            'solo las notas'   => [['notes' => 'Bajar lento']],
            'nombre en null'   => [['name' => null]],
        ];
    }

    /** @param array<mixed> $body */
    #[Test]
    #[DataProvider('bodiesWithAFieldThatIsNotText')]
    public function a_field_that_is_not_text_is_client_input_and_nothing_is_stored(array $body): void
    {
        $error = $this->failureOfController($this->controllerFor(self::ANA, $body));

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame(0, $this->exercises->count());
        $this->assertNothingWasSent();
    }

    /** @return array<string, array{array<mixed>}> */
    public static function bodiesWithAFieldThatIsNotText(): array
    {
        return [
            'nombre como lista' => [['name' => ['Press'], 'unilateral' => false]],
            'notas como lista'  => [['name' => 'Press', 'notes' => ['Bajar lento'], 'unilateral' => false]],
            'enlace como número' => [['name' => 'Press', 'videoUrl' => 5, 'unilateral' => false]],
            'unilateral como texto' => [['name' => 'Press', 'unilateral' => 'true']],
            'unilateral como número' => [['name' => 'Press', 'unilateral' => 1]],
        ];
    }

    /** El controller no atrapa nada: el 409 lo arma el manejador del bootstrap. */
    #[Test]
    public function a_repeated_name_goes_up_to_the_error_handler(): void
    {
        $this->store(self::ANA, 'Press');

        $error = $this->failureOfController($this->controllerFor(self::ANA, ['name' => 'press', 'unilateral' => false]));

        self::assertInstanceOf(ExerciseNameAlreadyExistsException::class, $error);
        $this->assertNothingWasSent();
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): CreateExerciseController
    {
        return new CreateExerciseController(
            new CreateExercise($this->exercises, $this->transaction),
            self::requestOf($owner, 'POST', '/training/exercises/create', $body),
        );
    }
}
