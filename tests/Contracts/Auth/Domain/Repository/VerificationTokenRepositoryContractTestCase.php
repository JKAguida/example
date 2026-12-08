<?php

declare(strict_types=1);

namespace Tests\Contracts\Auth\Domain\Repository;

use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Repository\VerificationTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;
use Throwable;

/**
 * Contrato de VerificationTokenRepositoryInterface: los mismos casos contra el adaptador de MySQL
 * (VerificationTokenRepositoryTest) y contra el fake (InMemoryVerificationTokenRepositoryTest). Ver
 * UserRepositoryContractTestCase.
 *
 * En MySQL un token solo se puede guardar si su usuario existe (clave foránea); por eso el contrato pide
 * los usuarios con givenUser() en vez de dar por hecho que basta con un id.
 */
abstract class VerificationTokenRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const RAMON = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BEGONA = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    protected const TOKEN_A = '019aff3e-5a1b-7c2d-8e3f-0000000000b1';
    protected const TOKEN_B = '019aff3e-5a1b-7c2d-8e3f-0000000000b2';
    protected const TOKEN_C = '019aff3e-5a1b-7c2d-8e3f-0000000000b3';
    protected const TOKEN_D = '019aff3e-5a1b-7c2d-8e3f-0000000000b4';
    protected const UNKNOWN_TOKEN = '019aff3e-5a1b-7c2d-8e3f-0000000000bf';

    protected VerificationTokenRepositoryInterface $tokens;

    protected UserId $ramon;
    protected UserId $begona;

    protected function setUp(): void
    {
        $this->tokens = $this->createRepository();
        $this->ramon = $this->givenUser(self::RAMON);
        $this->begona = $this->givenUser(self::BEGONA);
    }

    /** Un repositorio sin ningún token. Se llama antes que givenUser(). */
    abstract protected function createRepository(): VerificationTokenRepositoryInterface;

    /** Deja al usuario en condiciones de tener tokens y devuelve su id. */
    abstract protected function givenUser(string $userId): UserId;

    /** @return class-string<Throwable> lo que lanza este repositorio cuando se le repite una fila que no admite repetidos */
    abstract protected function rejectionOfARepeatedRow(): string;

    #[Test]
    public function it_finds_no_token_for_a_value_that_was_never_issued(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon));

        self::assertNull($this->tokens->findByTokenValue(self::value('f')));
    }

    #[Test]
    public function it_finds_no_token_of_a_type_the_user_does_not_have(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon));

        self::assertNull($this->tokens->findByTokenTypeAndUserId(TokenType::PasswordRecovery, $this->ramon), 'Ramón no tiene de ese tipo');
        self::assertNull($this->tokens->findByTokenTypeAndUserId(TokenType::EmailConfirmation, $this->begona), 'Begoña no tiene ninguno');
    }

    #[Test]
    #[DataProvider('tokenTypes')]
    public function a_saved_token_comes_back_with_every_field(TokenType $type): void
    {
        $token = self::token(self::TOKEN_A, 'a', $type, $this->ramon, '2031-12-31 23:59:58');

        $this->tokens->save($token);

        self::assertSameToken($token, $this->tokens->findByTokenValue($token->tokenValue()));
        self::assertSameToken($token, $this->tokens->findByTokenTypeAndUserId($type, $this->ramon));
    }

    /** @return array<string, array{TokenType}> */
    public static function tokenTypes(): array
    {
        return [
            'confirmación de cuenta' => [TokenType::EmailConfirmation],
            'recuperación de contraseña' => [TokenType::PasswordRecovery],
        ];
    }

    /**
     * La caducidad la decide PHP comparando la fecha guardada con la hora de ahora, así que la fecha tiene
     * que volver tal como se guardó. Un minuto de margen: si al guardar o al leer se moviera aunque fuera
     * una hora (una zona horaria mal aplicada), un token vigente volvería caducado, o al revés.
     */
    #[Test]
    public function a_token_is_as_expired_when_it_comes_back_as_when_it_was_saved(): void
    {
        $valid = self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon, self::fromNow('+1 minute'));
        $expired = self::token(self::TOKEN_B, 'b', TokenType::PasswordRecovery, $this->ramon, self::fromNow('-1 minute'));
        $this->tokens->save($valid);
        $this->tokens->save($expired);

        self::assertFalse($this->storedToken('a')->tokenExpiration()->isExpired(), 'al que le queda un minuto sigue vigente');
        self::assertTrue($this->storedToken('b')->tokenExpiration()->isExpired(), 'el que caducó hace un minuto sigue caducado');
    }

    /** El mismo usuario puede tener a la vez un token de cada flujo, y cada búsqueda encuentra el suyo. */
    #[Test]
    public function it_tells_apart_the_tokens_by_type_and_by_user(): void
    {
        $confirmation = self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon);
        $recovery = self::token(self::TOKEN_B, 'b', TokenType::PasswordRecovery, $this->ramon);
        $othersRecovery = self::token(self::TOKEN_C, 'c', TokenType::PasswordRecovery, $this->begona);
        $this->tokens->save($confirmation);
        $this->tokens->save($recovery);
        $this->tokens->save($othersRecovery);

        self::assertSameToken($confirmation, $this->tokens->findByTokenTypeAndUserId(TokenType::EmailConfirmation, $this->ramon));
        self::assertSameToken($recovery, $this->tokens->findByTokenTypeAndUserId(TokenType::PasswordRecovery, $this->ramon));
        self::assertSameToken($othersRecovery, $this->tokens->findByTokenTypeAndUserId(TokenType::PasswordRecovery, $this->begona));
        self::assertNull($this->tokens->findByTokenTypeAndUserId(TokenType::EmailConfirmation, $this->begona));

        self::assertSameToken($confirmation, $this->tokens->findByTokenValue(self::value('a')));
        self::assertSameToken($recovery, $this->tokens->findByTokenValue(self::value('b')));
        self::assertSameToken($othersRecovery, $this->tokens->findByTokenValue(self::value('c')));
    }

    /**
     * Los casos de uso borran los tokens anteriores antes de crear uno, así que lo normal es que haya uno
     * por usuario y tipo. Si quedaran dos, el puerto no dice cuál sale: solo que es uno de los dos.
     */
    #[Test]
    public function when_a_user_has_two_tokens_of_a_type_it_returns_one_of_them(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::PasswordRecovery, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_B, 'b', TokenType::PasswordRecovery, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_C, 'c', TokenType::PasswordRecovery, $this->begona));

        $found = $this->tokens->findByTokenTypeAndUserId(TokenType::PasswordRecovery, $this->ramon);

        self::assertNotNull($found);
        self::assertContains($found->tokenId()->value(), [self::TOKEN_A, self::TOKEN_B]);
    }

    #[Test]
    public function deleting_a_token_removes_only_that_token(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_B, 'b', TokenType::PasswordRecovery, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_C, 'c', TokenType::EmailConfirmation, $this->begona));

        $this->tokens->delete(TokenId::fromString(self::TOKEN_A));

        self::assertNull($this->tokens->findByTokenValue(self::value('a')), 'el borrado ya no sirve');
        self::assertNull($this->tokens->findByTokenTypeAndUserId(TokenType::EmailConfirmation, $this->ramon));
        self::assertNotNull($this->tokens->findByTokenValue(self::value('b')), 'el otro token de Ramón sigue');
        self::assertNotNull($this->tokens->findByTokenValue(self::value('c')), 'el de Begoña sigue');
    }

    #[Test]
    public function deleting_a_token_that_does_not_exist_changes_nothing(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon));

        $this->tokens->delete(TokenId::fromString(self::UNKNOWN_TOKEN));
        $this->tokens->delete(TokenId::fromString(self::UNKNOWN_TOKEN));

        self::assertNotNull($this->tokens->findByTokenValue(self::value('a')));
    }

    /**
     * Lo que usan PasswordRecovery y ResendConfirmationAccountToken para que el token nuevo sustituya al
     * anterior: se van todos los de ese tipo de ese usuario, y nada más.
     */
    #[Test]
    public function deleting_all_of_a_type_removes_every_token_of_that_type_of_that_user_and_nothing_else(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::PasswordRecovery, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_B, 'b', TokenType::PasswordRecovery, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_C, 'c', TokenType::EmailConfirmation, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_D, 'd', TokenType::PasswordRecovery, $this->begona));

        $this->tokens->deleteAllByTokenType($this->ramon, TokenType::PasswordRecovery);

        self::assertNull($this->tokens->findByTokenValue(self::value('a')));
        self::assertNull($this->tokens->findByTokenValue(self::value('b')));
        self::assertNull($this->tokens->findByTokenTypeAndUserId(TokenType::PasswordRecovery, $this->ramon));
        self::assertNotNull($this->tokens->findByTokenValue(self::value('c')), 'el de confirmación de Ramón sigue');
        self::assertNotNull($this->tokens->findByTokenValue(self::value('d')), 'el de recuperación de Begoña sigue');
    }

    #[Test]
    public function deleting_all_of_a_type_when_there_are_none_changes_nothing(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon));

        $this->tokens->deleteAllByTokenType($this->ramon, TokenType::PasswordRecovery);
        $this->tokens->deleteAllByTokenType($this->begona, TokenType::EmailConfirmation);

        self::assertNotNull($this->tokens->findByTokenValue(self::value('a')));
    }

    /**
     * Un token no cambia después de creado, así que save() solo crea: guardar dos veces el mismo es un
     * error de quien llama. El primero queda como estaba.
     */
    #[Test]
    public function saving_the_same_token_twice_is_rejected(): void
    {
        $token = self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon);
        $this->tokens->save($token);
        $sameIdOtherData = self::token(self::TOKEN_A, 'b', TokenType::PasswordRecovery, $this->ramon, '2032-02-03 04:05:06');

        $rejection = $this->catchFrom(fn() => $this->tokens->save($sameIdOtherData));

        self::assertInstanceOf($this->rejectionOfARepeatedRow(), $rejection, 'repetir el id de un token debe fallar');
        self::assertSameToken($token, $this->tokens->findByTokenValue(self::value('a')));
        self::assertNull($this->tokens->findByTokenValue(self::value('b')), 'lo del segundo intento no quedó guardado');
    }

    /**
     * La limpieza periódica (purge-expired-tokens): se van los tokens caducados de todos los usuarios, de
     * los dos tipos, y se quedan los vigentes. Dice cuántos borró.
     */
    #[Test]
    public function deleting_all_expired_removes_the_expired_tokens_of_every_user_and_says_how_many(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon, self::fromNow('-1 minute')));
        $this->tokens->save(self::token(self::TOKEN_B, 'b', TokenType::PasswordRecovery, $this->begona, self::fromNow('-2 days')));
        $this->tokens->save(self::token(self::TOKEN_C, 'c', TokenType::PasswordRecovery, $this->ramon, self::fromNow('+1 minute')));

        $deleted = $this->tokens->deleteAllExpired(new DateTimeImmutable());

        self::assertSame(2, $deleted);
        self::assertNull($this->tokens->findByTokenValue(self::value('a')));
        self::assertNull($this->tokens->findByTokenValue(self::value('b')));
        self::assertNotNull($this->tokens->findByTokenValue(self::value('c')));
    }

    #[Test]
    public function deleting_all_expired_when_nothing_expired_deletes_nothing(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon, self::fromNow('+1 minute')));

        self::assertSame(0, $this->tokens->deleteAllExpired(new DateTimeImmutable()));
        self::assertNotNull($this->tokens->findByTokenValue(self::value('a')));
    }

    /**
     * Un token con valores fijos. La caducidad va a segundos enteros: es la precisión que comparten el
     * adaptador y el fake.
     *
     * @param string $letter una letra hexadecimal: el valor del token son 64 de ellas (ver value())
     */
    protected static function token(
        string $tokenId,
        string $letter,
        TokenType $type,
        UserId $userId,
        string $expiration = '2031-01-02 03:04:05',
    ): VerificationToken {
        return VerificationToken::reconstitute(
            TokenId::fromString($tokenId),
            self::value($letter),
            TokenExpiration::fromString($expiration),
            $type,
            $userId,
        );
    }

    /** Un valor de token con la forma de los reales: 64 caracteres hexadecimales en minúsculas. */
    protected static function value(string $letter): TokenValue
    {
        return TokenValue::fromString(str_repeat($letter, 64));
    }

    /** Una fecha relativa a ahora, al segundo. */
    protected static function fromNow(string $modifier): string
    {
        return (new DateTimeImmutable($modifier))->format('Y-m-d H:i:s');
    }

    protected function storedToken(string $letter): VerificationToken
    {
        $token = $this->tokens->findByTokenValue(self::value($letter));
        self::assertNotNull($token, 'el token debería estar guardado');

        return $token;
    }

    protected static function assertSameToken(VerificationToken $expected, ?VerificationToken $actual): void
    {
        self::assertNotNull($actual, 'el token debería estar guardado');
        self::assertSame(self::fields($expected), self::fields($actual));
    }

    /** @return array<string, string> todos los campos de un token, con la caducidad al segundo */
    protected static function fields(VerificationToken $token): array
    {
        return [
            'tokenId' => $token->tokenId()->value(),
            'tokenValue' => $token->tokenValue()->value(),
            'tokenExpiration' => $token->tokenExpiration()->value()->format('Y-m-d H:i:s'),
            'tokenType' => $token->tokenType()->value,
            'userId' => $token->userId()->value(),
        ];
    }
}
