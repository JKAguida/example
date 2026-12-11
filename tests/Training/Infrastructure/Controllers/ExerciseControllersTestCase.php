<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Infrastructure\Http\Request;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;
use Tests\Doubles\Training\Domain\Repository\InMemoryRoutineRepository;
use Tests\Support\Http\RunsControllers;

/**
 * Base de los tests de los cuatro controllers de ejercicios: controller y caso de uso reales sobre el fake.
 * El usuario de la sesión lo pone en la petición CheckAuthMiddleware (setUserId), como en la app.
 */
abstract class ExerciseControllersTestCase extends TestCase
{
    use RunsControllers;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    protected InMemoryExerciseRepository $exercises;
    /** Lo usa DeleteExercise, que no borra un ejercicio que está en alguna rutina. */
    protected InMemoryRoutineRepository $routines;
    protected TransactionManagerSpy $transaction;

    protected function setUp(): void
    {
        $this->exercises = new InMemoryExerciseRepository();
        $this->routines = new InMemoryRoutineRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->startCapturing();
    }

    protected function tearDown(): void
    {
        $this->stopCapturing();
    }

    /** @param ?array<mixed> $body */
    protected static function requestOf(string $owner, string $method, string $path, ?array $body = null): Request
    {
        $request = Request::reconstitute($method, $path, $body, [], '203.0.113.7', 'Bearer access-token', 'Firefox');
        $request->setUserId($owner);

        return $request;
    }

    protected function store(string $owner, string $name, ?string $notes = null, ?string $url = null, bool $unilateral = false): string
    {
        $id = ExerciseId::generate();
        $this->exercises->save(Exercise::create($id, OwnerId::fromString($owner), ExerciseName::create($name), ExerciseNotes::fromOptional($notes), VideoUrl::fromOptional($url), $unilateral));

        return $id->value();
    }

    protected function stored(string $owner, string $id): ?Exercise
    {
        return $this->exercises->findByIdAndOwner(ExerciseId::fromString($id), OwnerId::fromString($owner));
    }
}
