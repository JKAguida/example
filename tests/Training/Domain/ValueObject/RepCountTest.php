<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\RepCount;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Las repeticiones que se hicieron en una serie: de 1 a 100, el mismo rango que el planeado (RepRange). Escribirlas
 * es opcional: sin ellas no hay RepCount, sino null. create() para el cliente (400), fromStored() para lo guardado.
 */
#[CoversClass(RepCount::class)]
final class RepCountTest extends TestCase
{
    #[Test]
    public function from_1_to_100_reps_are_accepted(): void
    {
        self::assertSame(1, RepCount::create(1)->value());
        self::assertSame(100, RepCount::create(100)->value());
        self::assertSame([1, 100], [RepCount::MIN, RepCount::MAX]);
    }

    #[Test]
    #[DataProvider('invalidReps')]
    public function reps_out_of_range_are_client_input(int $reps): void
    {
        $this->expectException(InvalidInputException::class);

        RepCount::create($reps);
    }

    /** @return array<string, array{int}> */
    public static function invalidReps(): array
    {
        return ['cero' => [0], 'ciento una' => [101], 'negativa' => [-1]];
    }

    #[Test]
    public function stored_reps_out_of_range_are_corrupted_data(): void
    {
        self::assertSame(12, RepCount::fromStored(12)->value());
        $this->expectException(CorruptedPersistedDataException::class);

        RepCount::fromStored(0);
    }
}
