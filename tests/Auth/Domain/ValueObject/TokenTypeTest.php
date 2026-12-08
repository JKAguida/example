<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\TokenType;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TokenType::fromString() es para el valor guardado en la base (verification_tokens.tokenType). Uno que el código no conoce es un dato
 * corrupto (500 CORRUPTED_DATA), como en los demás fromString(). El from() nativo de PHP lanzaba ValueError,
 * que salía como un error inesperado (500 SERVER_ERROR) (decidido el 2026-12-07).
 */
#[CoversClass(TokenType::class)]
final class TokenTypeTest extends TestCase
{
    #[Test]
    #[DataProvider('storedValues')]
    public function a_known_stored_value_gives_its_case(string $stored, TokenType $expected): void
    {
        self::assertSame($expected, TokenType::fromString($stored));
    }

    /** @return array<string, array{string, TokenType}> */
    public static function storedValues(): array
    {
        return [
            'confirmación de cuenta'    => ['email_confirmation', TokenType::EmailConfirmation],
            'recuperación de contraseña' => ['password_recovery', TokenType::PasswordRecovery],
        ];
    }

    /** Sin tolerancias: el valor tiene que ser exactamente el que guarda la app. */
    #[Test]
    #[DataProvider('unknownValues')]
    public function an_unknown_stored_value_is_corrupted_data(string $stored): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        TokenType::fromString($stored);
    }

    /** @return array<string, array{string}> */
    public static function unknownValues(): array
    {
        return [
            'un tipo que el código no conoce' => ['magic_link'],
            'en mayúsculas'                   => ['PASSWORD_RECOVERY'],
            'con un espacio detrás'           => ['password_recovery '],
            'el nombre del caso, no su valor' => ['PasswordRecovery'],
            'vacío'                           => [''],
        ];
    }

    /** El mensaje va al log: dice qué se esperaba y no copia el valor, como los demás fromString(). */
    #[Test]
    public function its_message_names_the_type_and_does_not_copy_the_value(): void
    {
        try {
            TokenType::fromString('magic_link');
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            self::assertStringContainsString('TokenType', $e->getMessage());
            self::assertStringNotContainsString('magic_link', $e->getMessage());
        }
    }
}
