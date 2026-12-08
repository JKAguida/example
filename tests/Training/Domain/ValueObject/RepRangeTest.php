<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\RepRange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Rango de repeticiones de una entrada: de 1 a 100, con mínimo ≤ máximo (un número fijo es 10-10). */
#[CoversClass(RepRange::class)]
final class RepRangeTest extends TestCase
{
    #[Test]
    #[DataProvider('validRanges')]
    public function a_rep_range_keeps_its_two_ends(int $min, int $max): void
    {
        $range = RepRange::create($min, $max);

        self::assertSame([$min, $max], [$range->min(), $range->max()]);
    }

    /** @return array<string, array{int, int}> */
    public static function validRanges(): array
    {
        return [
            'un rango'                => [8, 12],
            'un número fijo (10-10)'  => [10, 10],
            'los extremos permitidos' => [1, 100],
        ];
    }

    #[Test]
    #[DataProvider('invalidRanges')]
    public function an_invalid_rep_range_is_client_input(int $min, int $max): void
    {
        $this->expectException(InvalidInputException::class);

        RepRange::create($min, $max);
    }

    /** @return array<string, array{int, int}> */
    public static function invalidRanges(): array
    {
        return [
            'mínimo mayor que el máximo' => [12, 8],
            'mínimo 0'                   => [0, 8],
            'máximo 101'                 => [8, 101],
            'los dos negativos'          => [-5, -1],
        ];
    }

    #[Test]
    public function a_stored_invalid_rep_range_is_corrupted_data(): void
    {
        self::assertSame(8, RepRange::fromStored(8, 12)->min());
        $this->expectException(CorruptedPersistedDataException::class);

        RepRange::fromStored(12, 8);
    }
}
