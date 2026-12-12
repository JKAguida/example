<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\Side;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El lado de una serie hecha: izquierdo o derecho en un ejercicio unilateral, "los dos" (Both) en uno bilateral.
 * El cliente manda "left", "right" o null; la base guarda "both", "left" o "right".
 */
#[CoversClass(Side::class)]
final class SideTest extends TestCase
{
    #[Test]
    public function the_client_sends_left_right_or_null_for_a_bilateral_exercise(): void
    {
        self::assertSame(Side::Left, Side::fromRequest('left'));
        self::assertSame(Side::Right, Side::fromRequest('right'));
        self::assertSame(Side::Both, Side::fromRequest(null));
    }

    /** "both" es la forma de guardarlo, no algo que mande el cliente: un bilateral va sin lado (null). */
    #[Test]
    #[DataProvider('unknownRequestValues')]
    public function anything_else_from_the_client_is_invalid_input(string $value): void
    {
        $this->expectException(InvalidInputException::class);

        Side::fromRequest($value);
    }

    /** @return array<string, array{string}> */
    public static function unknownRequestValues(): array
    {
        return [
            'both'          => ['both'],
            'en mayúsculas' => ['LEFT'],
            'en español'    => ['izquierda'],
            'la inicial'    => ['L'],
            'vacío'         => [''],
        ];
    }

    #[Test]
    public function a_known_stored_value_gives_its_case(): void
    {
        self::assertSame(Side::Both, Side::fromString('both'));
        self::assertSame(Side::Left, Side::fromString('left'));
        self::assertSame(Side::Right, Side::fromString('right'));
    }

    #[Test]
    #[DataProvider('unknownStoredValues')]
    public function an_unknown_stored_value_is_corrupted_data(string $stored): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        Side::fromString($stored);
    }

    /** @return array<string, array{string}> */
    public static function unknownStoredValues(): array
    {
        return ['en mayúsculas' => ['Left'], 'el nombre del caso' => ['Both'], 'vacío' => ['']];
    }
}
