<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\UseCase\ResetPassword;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\Exception\InvalidTokenTypeException;
use App\Auth\Domain\Exception\TokenExpiredException;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Cambiar la contraseña con el enlace del correo de recuperación. El token debe existir, ser de
 * recuperación y no haber caducado. Entonces, en una sola transacción: se guarda la contraseña nueva, la
 * cuenta queda confirmada, el token se gasta y se cierran todas las sesiones del usuario (quien tuviera la
 * contraseña vieja se queda fuera). Si algo falla antes de la transacción, no se toca nada.
 */
#[CoversClass(ResetPassword::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(RawPassword::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
final class ResetPasswordTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OTHER_USER_ID = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const OLD_PASSWORD = 'la contraseña de antes';
    private const NEW_PASSWORD = 'la contraseña nueva';

    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private InMemoryRefreshTokenRepository $sessions;
    private TransactionManagerSpy $transaction;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->transaction = new TransactionManagerSpy();
    }

    #[Test]
    public function a_live_recovery_token_changes_the_password_inside_one_transaction(): void
    {
        $this->storeUser();
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        $this->reset($token, self::NEW_PASSWORD);

        self::assertSame(FakePasswordHash::currentHashOf(self::NEW_PASSWORD), $this->storedUser()->password()->value());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** El enlace sirve una sola vez: usarlo de nuevo es como usar un token que no existe. */
    #[Test]
    public function the_token_is_used_up_and_does_not_work_a_second_time(): void
    {
        $this->storeUser();
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');
        $this->reset($token, self::NEW_PASSWORD);

        $error = $this->failureOfReset($token, 'otra contraseña distinta');

        self::assertInstanceOf(InvalidTokenException::class, $error);
        self::assertSame(FakePasswordHash::currentHashOf(self::NEW_PASSWORD), $this->storedUser()->password()->value());
    }

    /** Quien tuviera una sesión abierta con la contraseña vieja se queda fuera. Las de otra persona no se tocan. */
    #[Test]
    public function every_session_of_the_user_is_closed_and_other_users_keep_theirs(): void
    {
        $this->storeUser();
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');
        $here = $this->storeSessionOf(self::USER_ID);
        $otherDevice = $this->storeSessionOf(self::USER_ID);
        $ofSomeoneElse = $this->storeSessionOf(self::OTHER_USER_ID);

        $this->reset($token, self::NEW_PASSWORD);

        self::assertNull($this->sessions->findByTokenValue($here->tokenValue()));
        self::assertNull($this->sessions->findByTokenValue($otherDevice->tokenValue()));
        self::assertNotNull($this->sessions->findByTokenValue($ofSomeoneElse->tokenValue()));
    }

    /** Aparte de la contraseña (y la confirmación, ver abajo), la cuenta no cambia. */
    #[Test]
    public function it_changes_nothing_else_of_the_account(): void
    {
        $this->storeUser(verified: false);
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        $this->reset($token, self::NEW_PASSWORD);

        $user = $this->storedUser();
        self::assertSame('Ana', $user->userName()->value());
        self::assertSame('López', $user->lastName()->value());
        self::assertSame('ana@example.com', $user->email()->value());
    }

    /**
     * Una cuenta sin confirmar queda confirmada (desde el 2026-12-07; antes seguía sin confirmar). El enlace
     * llegó al buzón, igual que el de confirmación, y la contraseña nueva la elige quien lo tiene: es la
     * salida del dueño de un email que otro registró con su propia contraseña, porque confirmar pide la
     * contraseña de la cuenta (ver AccountConfirmTest).
     */
    #[Test]
    public function an_unverified_account_is_confirmed_by_setting_a_new_password(): void
    {
        $this->storeUser(verified: false);
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        $this->reset($token, self::NEW_PASSWORD);

        self::assertTrue($this->storedUser()->isVerified());
    }

    /** Si la contraseña nueva no cumple la regla, tampoco se confirma: no cambia nada. */
    #[Test]
    public function an_unverified_account_stays_unverified_if_the_new_password_is_rejected(): void
    {
        $this->storeUser(verified: false);
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        try {
            $this->reset($token, 'corta');
            self::fail('Se esperaba que la contraseña corta se rechazara');
        } catch (InvalidInputException) {
        }

        self::assertFalse($this->storedUser()->isVerified());
    }

    #[Test]
    public function a_token_that_does_not_exist_is_rejected_and_nothing_changes(): void
    {
        $this->storeUser();
        $this->storeSessionOf(self::USER_ID);

        $error = $this->failureOfReset(str_repeat('0a', 32), self::NEW_PASSWORD);

        self::assertInstanceOf(InvalidTokenException::class, $error);
        $this->assertNothingChanged();
    }

    /** El enlace de confirmar la cuenta no sirve para cambiar la contraseña, y no se gasta al intentarlo. */
    #[Test]
    public function a_token_of_another_flow_is_rejected_and_nothing_changes(): void
    {
        $this->storeUser();
        $this->storeSessionOf(self::USER_ID);
        $token = $this->storeToken(TokenType::EmailConfirmation, '+10 minutes');

        $error = $this->failureOfReset($token, self::NEW_PASSWORD);

        self::assertInstanceOf(InvalidTokenTypeException::class, $error);
        $this->assertNothingChanged();
        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()));
    }

    #[Test]
    public function an_expired_token_is_rejected_and_nothing_changes(): void
    {
        $this->storeUser();
        $this->storeSessionOf(self::USER_ID);
        $token = $this->storeToken(TokenType::PasswordRecovery, '-1 minute');

        $error = $this->failureOfReset($token, self::NEW_PASSWORD);

        self::assertInstanceOf(TokenExpiredException::class, $error);
        $this->assertNothingChanged();
    }

    /** La contraseña la escribe el cliente (400). El token no se gasta: puede corregirla y volver a intentarlo. */
    #[Test]
    public function a_password_that_breaks_the_rule_is_rejected_and_the_token_still_works(): void
    {
        $this->storeUser();
        $this->storeSessionOf(self::USER_ID);
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        $error = $this->failureOfReset($token, '1234567');

        self::assertInstanceOf(InvalidInputException::class, $error);
        $this->assertNothingChanged();
        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()));
    }

    /** El token se mira primero: sin un enlace válido la respuesta es "token no válido", diga lo que diga la contraseña. */
    #[Test]
    public function the_token_is_checked_before_the_password(): void
    {
        $this->storeUser();

        $error = $this->failureOfReset(str_repeat('0a', 32), '1234567');

        self::assertInstanceOf(InvalidTokenException::class, $error);
    }

    /** No debería pasar (al borrar un usuario la base borra sus tokens): si pasa, es un dato corrupto (500). */
    #[Test]
    public function a_token_whose_user_no_longer_exists_fails_as_corrupted_data(): void
    {
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        $error = $this->failureOfReset($token, self::NEW_PASSWORD);

        self::assertInstanceOf(CorruptedPersistedDataException::class, $error);
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function if_the_new_password_cannot_be_saved_it_is_rolled_back(): void
    {
        $users = new class extends InMemoryUserRepository {
            public bool $failSaves = false;

            public function save(User $user): void
            {
                if ($this->failSaves) {
                    throw new RuntimeException('la base no responde');
                }
                parent::save($user);
            }
        };
        $this->users = $users;
        $this->storeUser();
        $users->failSaves = true;

        $this->assertResetIsRolledBack($this->storeToken(TokenType::PasswordRecovery, '+10 minutes'));
    }

    #[Test]
    public function if_the_token_cannot_be_used_up_it_is_rolled_back(): void
    {
        $this->tokens = new class extends InMemoryVerificationTokenRepository {
            public function delete(TokenId $id): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $this->storeUser();

        $this->assertResetIsRolledBack($this->storeToken(TokenType::PasswordRecovery, '+10 minutes'));
    }

    #[Test]
    public function if_the_sessions_cannot_be_closed_it_is_rolled_back(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function deleteAll(UserId $userId): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $this->storeUser();

        $this->assertResetIsRolledBack($this->storeToken(TokenType::PasswordRecovery, '+10 minutes'));
    }

    private function reset(VerificationToken|string $token, string $newPassword): void
    {
        $useCase = new ResetPassword(
            $this->tokens,
            $this->users,
            new FakePasswordHash(),
            $this->transaction,
            $this->sessions,
        );

        $useCase->reset($token instanceof VerificationToken ? $token->tokenValue()->value() : $token, $newPassword);
    }

    private function failureOfReset(VerificationToken|string $token, string $newPassword): \Throwable
    {
        try {
            $this->reset($token, $newPassword);
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el cambio de contraseña fallara');
    }

    /** Las tres escrituras van en la misma transacción: si una falla, se pide rollback y el error sale. */
    private function assertResetIsRolledBack(VerificationToken $token): void
    {
        $error = $this->failureOfReset($token, self::NEW_PASSWORD);

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    /** La contraseña sigue siendo la de antes, la sesión sigue abierta y no se abrió ninguna transacción. */
    private function assertNothingChanged(): void
    {
        self::assertSame(FakePasswordHash::currentHashOf(self::OLD_PASSWORD), $this->storedUser()->password()->value());
        self::assertSame(1, $this->sessions->count());
        self::assertSame([], $this->transaction->calls());
    }

    private function storeUser(bool $verified = true): void
    {
        $this->users->save(User::reconstitute(
            UserId::fromString(self::USER_ID),
            UserName::fromString('Ana'),
            LastName::fromString('López'),
            Email::fromString('ana@example.com'),
            Password::create(FakePasswordHash::currentHashOf(self::OLD_PASSWORD)),
            $verified,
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

    private function storeSessionOf(string $userId): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString($userId), 'Firefox', '203.0.113.7');
        $this->sessions->save($session);

        return $session;
    }
}
