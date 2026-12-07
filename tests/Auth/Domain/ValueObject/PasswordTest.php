<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\Password;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Password es el hash (el guardado en la base o el recién calculado), nunca lo que escribe el cliente.
 * Por eso un hash vacío es un problema del servidor: CorruptedPersistedDataException (500 + log).
 * Si el formato es de un hash no lo decide este value object sino el adaptador: ver PasswordHashTest.
 */
#[CoversClass(Password::class)]
final class PasswordTest extends TestCase
{
    /** Hash Argon2id de una contraseña inventada. */
    private const HASH = '$argon2id$v=19$m=65536,t=4,p=1$OHBTR3V3RWxzbFlSOWtnbw$LBREX62o4/UCqFIIKs+a9z+uHHDyWMrXmI71SqPgwlg';

    #[Test]
    public function it_keeps_the_hash_it_receives(): void
    {
        self::assertSame(self::HASH, Password::create(self::HASH)->value());
    }

    #[Test]
    public function it_treats_an_empty_hash_as_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        Password::create('');
    }
}
