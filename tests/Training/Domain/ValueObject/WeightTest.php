<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Peso opcional de una entrada: más de 0 y hasta 1000 kg, con 2 decimales como mucho. Se guarda en centésimas
 * de kilo (entero) para no arrastrar errores de coma flotante; sin peso es null (peso corporal).
 */
#[CoversClass(Weight::class)]
final class WeightTest extends TestCase
{
    #[Test]
    #[DataProvider('validWeights')]
    public function a_weight_is_kept_in_hundredths_of_a_kilo(int|float $kg, int $hundredths, float $asKg): void
    {
        $weight = Weight::fromKg($kg);

        self::assertSame($hundredths, $weight->hundredths());
        self::assertSame($asKg, $weight->kg());
    }

    /** @return array<string, array{int|float, int, float}> */
    public static function validWeights(): array
    {
        return [
            'un entero'                              => [20, 2000, 20.0],
            'medio kilo'                             => [22.5, 2250, 22.5],
            'dos decimales'                          => [12.25, 1225, 12.25],
            'el mínimo (0,01)'                       => [0.01, 1, 0.01],
            'el máximo (1000)'                       => [1000, 100000, 1000.0],
            // En binario no son exactos: 0,29 × 100 = 28,999… y 1,1 × 100 = 110,000…01. No son decimales de más.
            'por debajo en coma flotante'            => [0.29, 29, 0.29],
            'por encima en coma flotante'            => [1.1, 110, 1.1],
        ];
    }

    #[Test]
    #[DataProvider('invalidWeights')]
    public function an_invalid_weight_is_client_input(int|float $kg): void
    {
        $this->expectException(InvalidInputException::class);

        Weight::fromKg($kg);
    }

    /** @return array<string, array{int|float}> */
    public static function invalidWeights(): array
    {
        return [
            'cero (sin peso es null)' => [0],
            'negativo'                => [-2.5],
            'más de 1000'             => [1000.01],
            'tres decimales'          => [12.125],
            'infinito'                => [INF],
            'no es un número'         => [NAN],
        ];
    }

    /** MySQL devuelve DECIMAL(6,2) como texto con dos decimales. */
    #[Test]
    public function a_stored_weight_is_read_from_its_decimal_text(): void
    {
        self::assertSame(2250, Weight::fromStored('22.50')->hundredths());
        self::assertSame(100000, Weight::fromStored('1000.00')->hundredths());
    }

    #[Test]
    #[DataProvider('corruptedWeights')]
    public function a_stored_weight_that_breaks_the_rule_is_corrupted_data(string $stored): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        Weight::fromStored($stored);
    }

    /** @return array<string, array{string}> */
    public static function corruptedWeights(): array
    {
        return [
            'cero'            => ['0.00'],
            'más de 1000'     => ['1500.00'],
            'negativo'        => ['-1.00'],
            'no es un número' => ['abc'],
            'un decimal'      => ['22.5'],
            'tres decimales'  => ['12.345'],
            'con espacios'    => [' 22.50'],
            'sin punto'       => ['2250'],
        ];
    }
}
