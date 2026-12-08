<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\Sets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Series de una entrada de rutina: de 1 a 20. create() para el cliente (400), fromStored() para lo guardado (500). */
#[CoversClass(Sets::class)]
final class SetsTest extends TestCase
{
    #[Test]
    public function from_1_to_20_sets_are_accepted(): void
    {
        self::assertSame(1, Sets::create(1)->value());
        self::assertSame(20, Sets::create(20)->value());
    }

    #[Test]
    #[DataProvider('invalidSets')]
    public function sets_out_of_range_are_client_input(int $sets): void
    {
        $this->expectException(InvalidInputException::class);

        Sets::create($sets);
    }

    /** @return array<string, array{int}> */
    public static function invalidSets(): array
    {
        return ['cero' => [0], 'veintiuna' => [21], 'negativa' => [-1]];
    }

    #[Test]
    public function stored_sets_out_of_range_are_corrupted_data(): void
    {
        self::assertSame(4, Sets::fromStored(4)->value());
        $this->expectException(CorruptedPersistedDataException::class);

        Sets::fromStored(0);
    }
}
