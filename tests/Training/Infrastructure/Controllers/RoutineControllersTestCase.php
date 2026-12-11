<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Infrastructure\Http\Request;
use App\Training\Application\Service\RoutineEntriesOfOwner;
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
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;
use Tests\Doubles\Training\Domain\Repository\InMemoryRoutineRepository;
use Tests\Support\Http\RunsControllers;

/**
 * Base de los tests de los controllers de rutinas: controller y caso de uso reales sobre los fakes, como en
 * ExerciseControllersTestCase. El usuario de la sesión lo pone en la petición CheckAuthMiddleware.
 */
abstract class RoutineControllersTestCase extends TestCase
{
    use RunsControllers;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    protected InMemoryExerciseRepository $exercises;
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

    protected function entriesOfOwner(): RoutineEntriesOfOwner
    {
        return new RoutineEntriesOfOwner($this->exercises);
    }

    protected function storeExercise(string $owner, string $name, ?string $url = null, bool $unilateral = false): string
    {
        $id = ExerciseId::generate();
        $this->exercises->save(Exercise::create($id, OwnerId::fromString($owner), ExerciseName::create($name), null, VideoUrl::fromOptional($url), $unilateral));

        return $id->value();
    }

    /** @param list<string> $exerciseIds */
    protected function storeRoutine(string $owner, string $name, array $exerciseIds): string
    {
        $id = RoutineId::generate();
        $this->routines->save(Routine::create($id, OwnerId::fromString($owner), RoutineName::create($name), RoutineEntries::create(array_map(
            static fn(string $e) => new RoutineEntry(ExerciseId::fromString($e), Sets::create(3), RepRange::create(8, 12), null),
            $exerciseIds,
        ))));

        return $id->value();
    }

    protected function stored(string $owner, string $id): ?Routine
    {
        return $this->routines->findByIdAndOwner(RoutineId::fromString($id), OwnerId::fromString($owner));
    }

    /** @return array{exerciseId:string,sets:int,repsMin:int,repsMax:int,weightKg?:int|float|null} */
    protected static function entry(string $exerciseId, int $sets = 3, int $repsMin = 8, int $repsMax = 12, int|float|null $weightKg = null): array
    {
        return ['exerciseId' => $exerciseId, 'sets' => $sets, 'repsMin' => $repsMin, 'repsMax' => $repsMax, 'weightKg' => $weightKg];
    }
}
