<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Application\UseCase\ListExercises;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;

/** "Mis ejercicios": todos los del usuario de la sesión, con todos sus datos, por nombre. */
#[CoversClass(ListExercises::class)]
#[UsesClass(ExerciseResponseDTO::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(ExerciseNotes::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(UUIDv7::class)]
final class ListExercisesTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    private InMemoryExerciseRepository $exercises;

    protected function setUp(): void
    {
        $this->exercises = new InMemoryExerciseRepository();
    }

    #[Test]
    public function it_lists_only_the_exercises_of_the_owner_sorted_by_name(): void
    {
        $this->store(self::ANA, 'sentadilla', null, null);
        $this->store(self::BETO, 'Curl de bíceps', null, null);
        $this->store(self::ANA, 'Dominadas', 'Agarre prono', 'https://example.com/dominadas', true);

        $list = (new ListExercises($this->exercises))->execute(self::ANA);

        self::assertSame(['Dominadas', 'sentadilla'], array_map(static fn(ExerciseResponseDTO $e): string => $e->name(), $list));
        self::assertSame('Agarre prono', $list[0]->notes());
        self::assertSame('https://example.com/dominadas', $list[0]->videoUrl());
        self::assertNull($list[1]->notes());
        self::assertNull($list[1]->videoUrl());
        self::assertTrue($list[0]->unilateral());
        self::assertFalse($list[1]->unilateral());
    }

    #[Test]
    public function an_owner_without_exercises_gets_an_empty_list(): void
    {
        $this->store(self::BETO, 'Curl de bíceps', null, null);

        self::assertSame([], (new ListExercises($this->exercises))->execute(self::ANA));
    }

    private function store(string $owner, string $name, ?string $notes, ?string $url, bool $unilateral = false): void
    {
        $this->exercises->save(Exercise::create(
            ExerciseId::generate(),
            OwnerId::fromString($owner),
            ExerciseName::create($name),
            ExerciseNotes::fromOptional($notes),
            VideoUrl::fromOptional($url),
            $unilateral,
        ));
    }
}
