<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Training\Application\DTO\RoutineEntryRequestDTO;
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
use Tests\Contracts\CatchesWhatIsThrown;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;
use Tests\Doubles\Training\Domain\Repository\InMemoryRoutineRepository;

/** Lo que comparten los tests de los casos de uso de rutinas: los fakes, el espía de la transacción y ayudantes. */
abstract class RoutineUseCaseTestCase extends TestCase
{
    use CatchesWhatIsThrown;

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
    }

    protected function storeExercise(string $owner, string $name, ?string $videoUrl = null, bool $unilateral = false): string
    {
        $id = ExerciseId::generate();
        $this->exercises->save(Exercise::create($id, OwnerId::fromString($owner), ExerciseName::create($name), null, VideoUrl::fromOptional($videoUrl), $unilateral));

        return $id->value();
    }

    /** @param list<string> $exerciseIds */
    protected function storeRoutine(string $owner, string $name, array $exerciseIds): string
    {
        $id = RoutineId::generate();
        $this->routines->save(Routine::create(
            $id,
            OwnerId::fromString($owner),
            RoutineName::create($name),
            RoutineEntries::create(array_map(
                static fn(string $e) => new RoutineEntry(ExerciseId::fromString($e), Sets::create(3), RepRange::create(8, 12), null),
                $exerciseIds,
            )),
        ));

        return $id->value();
    }

    protected static function entry(string $exerciseId, int $sets = 3, int $repsMin = 8, int $repsMax = 12, int|float|null $weightKg = null): RoutineEntryRequestDTO
    {
        return new RoutineEntryRequestDTO($exerciseId, $sets, $repsMin, $repsMax, $weightKg);
    }

    protected function stored(string $routineId, string $owner): ?Routine
    {
        return $this->routines->findByIdAndOwner(RoutineId::fromString($routineId), OwnerId::fromString($owner));
    }

    /** @return list<array{string, int, int, int, ?int}> ejercicio, series, mínimo, máximo y peso en centésimas */
    protected static function describe(Routine $routine): array
    {
        return array_map(
            static fn(RoutineEntry $e) => [$e->exerciseId()->value(), $e->sets()->value(), $e->reps()->min(), $e->reps()->max(), $e->weight()?->hundredths()],
            $routine->entries()->all(),
        );
    }
}
