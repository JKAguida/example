<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\TokenValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El secreto de un token (confirmar cuenta, recuperar contraseña, refresh): 32 bytes aleatorios escritos en
 * hexadecimal, 64 caracteres, lo que cabe en la columna CHAR(64).
 */
#[CoversClass(TokenValue::class)]
final class TokenValueTest extends TestCase
{
    #[Test]
    public function it_generates_64_hexadecimal_characters(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', TokenValue::generate()->value());
    }

    #[Test]
    public function it_generates_a_different_value_each_time(): void
    {
        self::assertNotSame(TokenValue::generate()->value(), TokenValue::generate()->value());
    }

    /**
     * fromString() recibe el token del cliente (enlace del correo, cookie) o de la base, y solo sirve para
     * buscarlo: uno que no existe no se encuentra y sale como TOKEN_INVALID.
     */
    #[Test]
    public function it_keeps_the_value_it_receives(): void
    {
        $stored = str_repeat('0a', 32);

        self::assertSame($stored, TokenValue::fromString($stored)->value());
    }
}
