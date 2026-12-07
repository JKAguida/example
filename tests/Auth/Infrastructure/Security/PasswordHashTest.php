<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Security;

use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Infrastructure\Security\PasswordHash;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * El adaptador conoce el formato de los hashes y el dominio no. Por eso es él quien distingue "contraseña
 * incorrecta" (false: 401 BAD_CREDENTIALS) de "lo guardado no es un hash" (500 CORRUPTED_DATA).
 * Usa Argon2id de verdad: cada verificación tarda unas decenas de milisegundos.
 */
#[CoversClass(PasswordHash::class)]
#[UsesClass(Password::class)]
#[UsesClass(RawPassword::class)]
final class PasswordHashTest extends TestCase
{
    private const PASSWORD = 'una contraseña de ejemplo';

    /** Hashes de PASSWORD, uno con el algoritmo actual y otro con uno anterior. */
    private const ARGON2ID_HASH = '$argon2id$v=19$m=65536,t=4,p=1$OHBTR3V3RWxzbFlSOWtnbw$LBREX62o4/UCqFIIKs+a9z+uHHDyWMrXmI71SqPgwlg';
    private const BCRYPT_HASH = '$2y$10$epwLBVfJezYc8ME6gEL4eOBOSJYKc9tl3BgIh/RZJKdDJJeorlNBq';

    #[Test]
    public function it_accepts_the_right_password(): void
    {
        self::assertTrue(self::verify(self::PASSWORD, self::ARGON2ID_HASH));
    }

    #[Test]
    public function it_rejects_a_wrong_password(): void
    {
        self::assertFalse(self::verify('otra contraseña distinta', self::ARGON2ID_HASH));
    }

    /**
     * La comprobación pide un formato que PHP reconozca, no Argon2id: un hash de un algoritmo anterior sigue
     * valiendo, y el login lo rehace en Argon2id (rehash silencioso).
     */
    #[Test]
    public function it_still_verifies_a_hash_from_an_older_algorithm(): void
    {
        self::assertTrue(self::verify(self::PASSWORD, self::BCRYPT_HASH));
    }

    /**
     * Sin esta comprobación password_verify() devuelve false y el login responde BAD_CREDENTIALS: el dato
     * corrupto pasaría por una contraseña incorrecta y nadie se enteraría.
     */
    #[Test]
    #[DataProvider('storedValuesThatAreNotHashes')]
    public function it_treats_a_stored_value_that_is_not_a_hash_as_corrupted_data(string $stored): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        self::verify(self::PASSWORD, $stored);
    }

    /** @return array<string, array{string}> */
    public static function storedValuesThatAreNotHashes(): array
    {
        return [
            'texto cualquiera'          => ['abc'],
            'MD5 en hexadecimal'        => [md5(self::PASSWORD)],
            'contraseña en texto plano' => [self::PASSWORD],
        ];
    }

    /**
     * Si lo guardado es la contraseña en texto plano, copiarlo en el mensaje la escribiría en el log.
     */
    #[Test]
    public function the_corrupted_data_error_does_not_copy_the_stored_value(): void
    {
        try {
            self::verify(self::PASSWORD, self::PASSWORD);
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            self::assertStringNotContainsString(self::PASSWORD, $e->getMessage());
        }
    }

    private static function verify(string $typed, string $stored): bool
    {
        return (new PasswordHash())->verify(RawPassword::fromString($typed), Password::create($stored));
    }
}
