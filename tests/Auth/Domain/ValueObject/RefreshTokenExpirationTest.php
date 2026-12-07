<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Caducidad del refresh token, es decir, de la sesión: 7 días.
 * generate() calcula la de un token nuevo; fromString() lee la guardada.
 */
#[CoversClass(RefreshTokenExpiration::class)]
final class RefreshTokenExpirationTest extends TestCase
{
    #[Test]
    public function a_new_refresh_token_expires_in_7_days(): void
    {
        $before = new DateTimeImmutable();
        $expiration = RefreshTokenExpiration::generate()->value();
        $after = new DateTimeImmutable();

        self::assertGreaterThanOrEqual($before->modify('+7 days'), $expiration);
        self::assertLessThanOrEqual($after->modify('+7 days'), $expiration);
    }

    #[Test]
    public function a_new_refresh_token_is_not_expired(): void
    {
        self::assertFalse(RefreshTokenExpiration::generate()->isExpired());
    }

    #[Test]
    public function a_stored_expiration_in_the_past_is_expired(): void
    {
        self::assertTrue(RefreshTokenExpiration::fromString(self::storedDate('-1 minute'))->isExpired());
    }

    #[Test]
    public function a_stored_expiration_in_the_future_is_not_expired(): void
    {
        self::assertFalse(RefreshTokenExpiration::fromString(self::storedDate('+1 minute'))->isExpired());
    }

    #[Test]
    public function it_loads_the_stored_date_and_time(): void
    {
        $expiration = RefreshTokenExpiration::fromString('2026-12-07 10:30:00')->value();

        self::assertSame('2026-12-07 10:30:00', $expiration->format('Y-m-d H:i:s'));
    }

    /** El error de PHP va como excepción previa: es lo que el log necesita para saber qué falló. */
    #[Test]
    public function it_treats_a_stored_value_that_is_not_a_date_as_corrupted_data(): void
    {
        try {
            RefreshTokenExpiration::fromString('no es una fecha');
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
