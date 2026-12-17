<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\ActivityColor;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** El color de una actividad: uno de los ocho de la paleta, escrito igual en la petición y en la base. */
#[CoversClass(ActivityColor::class)]
final class ActivityColorTest extends TestCase
{
    /** Los nombres están también en el ENUM de la migración y en el CSS: cambiar uno tiene que romper un test. */
    #[Test]
    public function the_palette_has_these_eight_colors(): void
    {
        self::assertSame(
            ['gray', 'red', 'orange', 'yellow', 'green', 'teal', 'blue', 'purple'],
            array_map(static fn (ActivityColor $color): string => $color->value, ActivityColor::cases()),
        );
    }

    #[Test]
    public function a_color_of_the_palette_is_accepted_from_the_client_and_from_the_database(): void
    {
        self::assertSame(ActivityColor::Teal, ActivityColor::fromRequest('teal'));
        self::assertSame(ActivityColor::Teal, ActivityColor::fromString('teal'));
    }

    #[Test]
    #[DataProvider('unknownColors')]
    public function any_other_color_from_the_client_is_invalid_input(string $value): void
    {
        $this->expectException(InvalidInputException::class);

        ActivityColor::fromRequest($value);
    }

    #[Test]
    #[DataProvider('unknownColors')]
    public function any_other_stored_color_is_corrupted_data(string $value): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        ActivityColor::fromString($value);
    }

    /** @return array<string, array{string}> */
    public static function unknownColors(): array
    {
        return [
            'fuera de la paleta' => ['pink'],
            'en mayúsculas'      => ['Teal'],
            'en hexadecimal'     => ['#008080'],
            'con un espacio'     => ['teal '],
            'vacío'              => [''],
        ];
    }
}
