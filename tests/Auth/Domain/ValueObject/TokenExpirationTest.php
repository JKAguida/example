<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Caducidad de los tokens de verificación (confirmar cuenta, recuperar contraseña): 30 minutos.
 * generate() calcula la de un token nuevo; fromString() lee la guardada.
 */
#[CoversClass(TokenExpiration::class)]
final class TokenExpirationTest extends TestCase
{
    #[Test]
    public function a_new_token_expires_in_30_minutes(): void
    {
        $before = new DateTimeImmutable();
        $expiration = TokenExpiration::generate()->value();
        $after = new DateTimeImmutable();

        self::assertGreaterThanOrEqual($before->modify('+30 minutes'), $expiration);
        self::assertLessThanOrEqual($after->modify('+30 minutes'), $expiration);
    }

    #[Test]
    public function a_new_token_is_not_expired(): void
    {
        self::assertFalse(TokenExpiration::generate()->isExpired());
    }

    #[Test]
    public function a_stored_expiration_in_the_past_is_expired(): void
    {
        self::assertTrue(TokenExpiration::fromString(self::storedDate('-1 minute'))->isExpired());
    }

    #[Test]
    public function a_stored_expiration_in_the_future_is_not_expired(): void
    {
        self::assertFalse(TokenExpiration::fromString(self::storedDate('+1 minute'))->isExpired());
    }

    #[Test]
    public function it_loads_the_stored_date_and_time(): void
    {
        $expiration = TokenExpiration::fromString('2026-12-07 10:30:00')->value();

        self::assertSame('2026-12-07 10:30:00', $expiration->format('Y-m-d H:i:s'));
    }

    /** El error de PHP va como excepción previa: es lo que el log necesita para saber qué falló. */
    #[Test]
    public function it_treats_a_stored_value_that_is_not_a_date_as_corrupted_data(): void
    {
        try {
            TokenExpiration::fromString('no es una fecha');
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            self::assertInstanceOf(\Exception::class, $e->getPrevious());
        }
    }

    /** Una fecha relativa a ahora, en el formato en que la devuelve la columna TIMESTAMP de MySQL. */
    private static function storedDate(string $relativeToNow): string
    {
        return (new DateTimeImmutable($relativeToNow))->format('Y-m-d H:i:s');
    }
}
