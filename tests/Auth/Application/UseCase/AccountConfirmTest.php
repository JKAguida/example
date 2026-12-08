<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\UseCase\AccountConfirm;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Exception\InvalidCredentialsException;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\Exception\InvalidTokenTypeException;
use App\Auth\Domain\Exception\TokenExpiredException;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Confirmar la cuenta con el enlace del correo: el token debe existir, ser de confirmación y no haber
 * caducado, y quien confirma tiene que dar la contraseña de la cuenta. Entonces el usuario queda verificado
 * y el token se borra, las dos cosas en una transacción. Si algo falla antes de la transacción, no se toca
 * nada.
 *
 * La contraseña se pide desde el 2026-12-07. Sin ella, quien registrara un email ajeno con su contraseña se
 * quedaba con la cuenta en cuanto el dueño del buzón hacía clic en el enlace. Ahora hacen falta el buzón y
 * la contraseña; el dueño que no la conoce la cambia con "recuperar contraseña", que también confirma.
 */
#[CoversClass(AccountConfirm::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(RawPassword::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
final class AccountConfirmTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    /** La de la cuenta. Empieza y acaba en espacio: si alguien la recortara, el test lo notaría. */
    private const PASSWORD = ' la contraseña de Ana ';

    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private TransactionManagerSpy $transaction;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->transaction = new TransactionManagerSpy();
    }

    #[Test]
    public function a_valid_token_confirms_the_account_and_is_used_up(): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeToken(TokenType::EmailConfirmation, '+10 minutes');

        $this->useCase()->confirmAccount($token->tokenValue()->value(), self::PASSWORD);

        self::assertTrue($this->storedUser()->isVerified());
        self::assertNull($this->tokens->findByTokenValue($token->tokenValue()), 'el token ya no debe servir');
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /**
     * El ataque: alguien registró el email de Ana con su propia contraseña y no confirmó. Ana recibe el
     * enlace y hace clic, pero no conoce esa contraseña: la cuenta no se confirma y el enlace sigue sirviendo
     * (a Ana le toca recuperar la contraseña). Sale como BAD_CREDENTIALS, igual que en el login.
     */
    #[Test]
    #[DataProvider('passwordsThatAreNotTheAccounts')]
    public function whoever_does_not_know_the_password_of_the_account_cannot_confirm_it(string $password): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeToken(TokenType::EmailConfirmation, '+10 minutes');

        $this->confirmExpecting(InvalidCredentialsException::class, $token->tokenValue()->value(), $password);

        self::assertFalse($this->storedUser()->isVerified());
        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()), 'el enlace no se gasta');
        self::assertSame([], $this->transaction->calls());
    }

    /** @return array<string, array{string}> */
    public static function passwordsThatAreNotTheAccounts(): array
    {
        return [
            'otra contraseña'      => ['la contraseña del dueño del buzón'],
            'la misma, recortada'  => [trim(self::PASSWORD)],
            'vacía'                => [''],
        ];
    }

    /** El token se mira antes que la contraseña: sin un enlace válido no se llega a comprobar ninguna. */
    #[Test]
    public function an_unknown_token_is_rejected_before_looking_at_the_password(): void
    {
        $this->storeUnverifiedUser();

        $this->confirmExpecting(InvalidTokenException::class, str_repeat('0a', 32), 'una contraseña equivocada');
    }

    #[Test]
    public function an_unknown_token_is_rejected_without_touching_anything(): void
    {
        $this->storeUnverifiedUser();

        $this->confirmExpecting(InvalidTokenException::class, str_repeat('0a', 32));

        self::assertFalse($this->storedUser()->isVerified());
        self::assertSame([], $this->transaction->calls());
    }

    /** Un enlace de recuperar contraseña no confirma la cuenta, aunque sea válido para su flujo. */
    #[Test]
    public function a_password_recovery_token_cannot_confirm_the_account(): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        $this->confirmExpecting(InvalidTokenTypeException::class, $token->tokenValue()->value());

        self::assertFalse($this->storedUser()->isVerified());
        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()), 'sigue sirviendo para su flujo');
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function an_expired_token_cannot_confirm_the_account(): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeToken(TokenType::EmailConfirmation, '-1 minute');

        $this->confirmExpecting(TokenExpiredException::class, $token->tokenValue()->value());

        self::assertFalse($this->storedUser()->isVerified());
        self::assertSame([], $this->transaction->calls());
    }

    /** El token apunta a un usuario que no está: la base es incoherente, no es culpa del cliente (500). */
    #[Test]
    public function a_token_whose_user_does_not_exist_is_corrupted_data(): void
    {
        $token = $this->storeToken(TokenType::EmailConfirmation, '+10 minutes');

        $this->confirmExpecting(CorruptedPersistedDataException::class, $token->tokenValue()->value());

        self::assertSame([], $this->transaction->calls());
    }

    /**
     * Si el borrado del token falla dentro de la transacción, se pide rollback (para que el usuario no quede
     * verificado con un token que sigue sirviendo) y el error sale tal cual hacia el manejador.
     */
    #[Test]
    public function if_the_token_cannot_be_deleted_the_transaction_is_rolled_back_and_the_error_kept(): void
    {
        $failingTokens = new class extends InMemoryVerificationTokenRepository {
            public function delete(TokenId $id): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $this->tokens = $failingTokens;
        $this->storeUnverifiedUser();
        $token = $this->storeToken(TokenType::EmailConfirmation, '+10 minutes');

        try {
            $this->useCase()->confirmAccount($token->tokenValue()->value(), self::PASSWORD);
            self::fail('Se esperaba que el error del borrado saliera');
        } catch (RuntimeException $e) {
            self::assertSame('la base no responde', $e->getMessage());
        }

        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    private function useCase(): AccountConfirm
    {
        return new AccountConfirm($this->tokens, $this->users, new FakePasswordHash(), $this->transaction);
    }

    /** @param class-string<\Throwable> $expected */
    private function confirmExpecting(string $expected, string $tokenValue, string $password = self::PASSWORD): void
    {
        try {
            $this->useCase()->confirmAccount($tokenValue, $password);
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e);

            return;
        }

        self::fail("Se esperaba $expected");
    }

    private function storeUnverifiedUser(): void
    {
        $this->users->save(User::reconstitute(
            UserId::fromString(self::USER_ID),
            UserName::fromString('Ana'),
            LastName::fromString('López'),
            Email::fromString('ana@example.com'),
            Password::create(FakePasswordHash::currentHashOf(self::PASSWORD)),
            false,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
    }

    private function storedUser(): User
    {
        $user = $this->users->findById(UserId::fromString(self::USER_ID));
        self::assertNotNull($user);

        return $user;
    }

    /** Un token del usuario, guardado, con la caducidad relativa a ahora. */
    private function storeToken(TokenType $type, string $expiresRelativeToNow): VerificationToken
    {
        $token = VerificationToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            TokenExpiration::fromString((new DateTimeImmutable($expiresRelativeToNow))->format('Y-m-d H:i:s')),
            $type,
            UserId::fromString(self::USER_ID),
        );
        $this->tokens->save($token);

        return $token;
    }
}
