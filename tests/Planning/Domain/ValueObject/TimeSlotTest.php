<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El horario de una actividad: inicio y fin HH:MM, los dos o ninguno. Un fin menor que el inicio es del día siguiente,
 * y un fin 00:00 es la medianoche con la que acaba el día.
 */
#[CoversClass(TimeSlot::class)]
final class TimeSlotTest extends TestCase
{
    #[Test]
    #[DataProvider('validSlots')]
    public function it_keeps_both_times_and_knows_if_it_goes_into_the_next_day(string $start, string $end, bool $continues): void
    {
        $slot = TimeSlot::create($start, $end);

        self::assertSame($start, $slot->start());
        self::assertSame($end, $slot->end());
        self::assertSame($continues, $slot->continuesNextDay());
    }

    /** @return array<string, array{string, string, bool}> */
    public static function validSlots(): array
    {
        return [
            'por la mañana'                 => ['09:00', '10:30', false],
            'un minuto'                     => ['09:00', '09:01', false],
            'el día entero menos un minuto' => ['00:00', '23:59', false],
            'acaba a medianoche'            => ['22:00', '00:00', false],
            'el último minuto del día'      => ['23:59', '00:00', false],
            'pasa un minuto de medianoche'  => ['22:00', '00:01', true],
            'de noche'                      => ['23:00', '07:00', true],
            'casi 24 horas'                 => ['09:00', '08:59', true],
        ];
    }

    #[Test]
    #[DataProvider('invalidSlots')]
    public function it_rejects_anything_else_as_client_input(string $start, string $end): void
    {
        $this->expectException(InvalidInputException::class);

        TimeSlot::create($start, $end);
    }

    /** @return array<string, array{string, string}> */
    public static function invalidSlots(): array
    {
        return [
            'inicio y fin iguales'       => ['09:00', '09:00'],
            'de medianoche a medianoche' => ['00:00', '00:00'],
            'las 24:00'                  => ['22:00', '24:00'],
            'minuto 60'                  => ['09:60', '11:00'],
            'sin el cero delante'        => ['9:00', '10:00'],
            'con segundos'               => ['09:00:00', '10:00:00'],
            'con AM y PM'                => ['09:00 AM', '10:00 AM'],
            'fin vacío'                  => ['09:00', ''],
            'los dos vacíos'             => ['', ''],
            'con un salto de línea'      => ['09:00', "10:00\n"],
        ];
    }

    #[Test]
    public function without_any_time_there_is_no_slot(): void
    {
        self::assertNull(TimeSlot::fromOptional(null, null));
        self::assertNull(TimeSlot::fromStored(null, null));
        self::assertSame('09:00', TimeSlot::fromOptional('09:00', '10:00')?->start());
    }

    #[Test]
    #[DataProvider('halfSlots')]
    public function only_one_of_the_two_times_is_invalid_input(?string $start, ?string $end): void
    {
        $this->expectException(InvalidInputException::class);

        TimeSlot::fromOptional($start, $end);
    }

    /** @return array<string, array{?string, ?string}> */
    public static function halfSlots(): array
    {
        return ['solo inicio' => ['09:00', null], 'solo fin' => [null, '10:00']];
    }

    /** MySQL devuelve una columna TIME con segundos. */
    #[Test]
    public function a_stored_slot_loads_without_its_seconds(): void
    {
        $slot = TimeSlot::fromStored('23:00:00', '07:00:00');

        self::assertSame('23:00', $slot?->start());
        self::assertSame('07:00', $slot->end());
    }

    #[Test]
    #[DataProvider('corruptedSlots')]
    public function a_stored_slot_that_breaks_the_rule_is_corrupted_data(?string $start, ?string $end): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        TimeSlot::fromStored($start, $end);
    }

    /** @return array<string, array{?string, ?string}> */
    public static function corruptedSlots(): array
    {
        return [
            'solo inicio'             => ['09:00:00', null],
            'solo fin'                => [null, '10:00:00'],
            'iguales'                 => ['09:00:00', '09:00:00'],
            'segundos que no son 0'   => ['09:00:30', '10:00:00'],
            'TIME admite más de 24 h' => ['09:00:00', '25:00:00'],
            'TIME admite negativos'   => ['-09:00:00', '10:00:00'],
        ];
    }
}
