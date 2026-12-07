<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\LoginRequestDTO;
use App\Auth\Application\DTO\LoginResponseDTO;
use App\Auth\Application\UseCase\Login;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Exception\AccountNotVerifiedException;
use App\Auth\Domain\Exception\InvalidCredentialsException;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Auth\Application\Security\FakeTokenGenerator;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\CookieManagerSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Iniciar sesión: la cuenta debe existir, estar confirmada y la contraseña coincidir. Entonces se abre una
 * sesión (refresh token guardado y en una cookie httpOnly) y se devuelve un access token. Si el hash
 * guardado es de un algoritmo anterior, se rehace sin que el usuario lo note.
 */
#[CoversClass(Login::class)]
#[UsesClass(LoginRequestDTO::class)]
#[UsesClass(LoginResponseDTO::class)]
#[UsesClass(User::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(RawPassword::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
final class LoginTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const EMAIL = 'ana@example.com';
    private const PASSWORD = 'una contraseña de ejemplo';
    private const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';
    private const IP = '203.0.113.7';
    private const STORED_AT = '2026-12-01 10:00:00';

    private InMemoryUserRepository $users;
    private InMemoryRefreshTokenRepository $sessions;
    private TransactionManagerSpy $transaction;
    private CookieManagerSpy $cookies;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->cookies = new CookieManagerSpy();
    }

    #[Test]
    public function the_right_credentials_return_the_access_token_of_that_user(): void
    {
        $this->storeUser();

        $response = $this->login(self::EMAIL, self::PASSWORD);

        self::assertSame(FakeTokenGenerator::tokenFor(self::USER_ID), $response->accessToken());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** La sesión se guarda con el navegador y la ip, y su secreto viaja en una cookie que JavaScript no puede leer. */
    #[Test]
    public function the_right_credentials_open_a_session_in_an_http_only_cookie(): void
    {
        $this->storeUser();

        $before = time();
        $this->login(self::EMAIL, self::PASSWORD);
        $after = time();

        self::assertCount(1, $this->cookies->sets());
        $cookie = $this->cookies->sets()[0];
        self::assertSame('refreshTokenJKApp', $cookie['key']);
        self::assertTrue($cookie['options']['httpOnly']);
        self::assertTrue($cookie['options']['secure']);
        self::assertSame('Lax', $cookie['options']['sameSite']);
        self::assertGreaterThanOrEqual($before + 7 * 24 * 60 * 60, $cookie['options']['expires']);
        self::assertLessThanOrEqual($after + 7 * 24 * 60 * 60, $cookie['options']['expires']);

        $session = $this->sessions->findByTokenValue(TokenValue::fromString($cookie['value']));
        self::assertNotNull($session, 'la cookie debe llevar el secreto de una sesión guardada');
        self::assertSame(self::USER_ID, $session->userId()->value());
        self::assertSame(self::USER_AGENT, $session->userAgent());
        self::assertSame(self::IP, $session->ip());
    }

    #[Test]
    public function an_unknown_email_is_rejected_as_bad_credentials(): void
    {
        $this->storeUser();

        $this->loginExpecting(InvalidCredentialsException::class, 'nadie@example.com', self::PASSWORD);

        $this->assertNoSessionWasOpened();
    }

    #[Test]
    public function a_wrong_password_is_rejected_as_bad_credentials(): void
    {
        $this->storeUser();

        $this->loginExpecting(InvalidCredentialsException::class, self::EMAIL, 'otra contraseña distinta');

        $this->assertNoSessionWasOpened();
    }

    /**
     * Desde fuera no se debe poder saber si un email está registrado: "no existe" y "contraseña incorrecta"
     * tienen que salir con la misma excepción y el mismo mensaje (401 BAD_CREDENTIALS).
     */
    #[Test]
    public function an_unknown_email_and_a_wrong_password_fail_in_exactly_the_same_way(): void
    {
        $this->storeUser();

        $unknownEmail = $this->failureOf('nadie@example.com', self::PASSWORD);
        $wrongPassword = $this->failureOf(self::EMAIL, 'otra contraseña distinta');

        self::assertSame($unknownEmail::class, $wrongPassword::class);
        self::assertSame($unknownEmail->getMessage(), $wrongPassword->getMessage());
    }

    #[Test]
    public function an_account_that_is_not_confirmed_cannot_log_in(): void
    {
        $this->storeUser(verified: false);

        $this->loginExpecting(AccountNotVerifiedException::class, self::EMAIL, self::PASSWORD);

        $this->assertNoSessionWasOpened();
    }

    /**
     * "Cuenta no confirmada" revela que la cuenta existe: solo se le dice a quien acierta la contraseña.
     * Con una contraseña incorrecta, una cuenta sin confirmar falla igual que un email que no existe.
     */
    #[Test]
    public function an_account_that_is_not_confirmed_with_a_wrong_password_is_rejected_as_bad_credentials(): void
    {
        $this->storeUser(verified: false);

        $this->loginExpecting(InvalidCredentialsException::class, self::EMAIL, 'otra contraseña distinta');

        $this->assertNoSessionWasOpened();
    }

    #[Test]
    public function a_malformed_email_is_rejected_as_client_input(): void
    {
        $this->loginExpecting(InvalidInputException::class, 'ana.example.com', self::PASSWORD);
    }

    #[Test]
    public function a_hash_from_an_older_algorithm_is_redone_on_login(): void
    {
        $this->storeUser(hash: FakePasswordHash::oldHashOf(self::PASSWORD));

        $this->login(self::EMAIL, self::PASSWORD);

        self::assertSame(FakePasswordHash::currentHashOf(self::PASSWORD), $this->storedUser()->password()->value());
    }

    #[Test]
    public function an_up_to_date_hash_is_left_alone(): void
    {
        $this->storeUser(hash: FakePasswordHash::currentHashOf(self::PASSWORD));

        $this->login(self::EMAIL, self::PASSWORD);

        $user = $this->storedUser();
        self::assertSame(FakePasswordHash::currentHashOf(self::PASSWORD), $user->password()->value());
        self::assertSame(self::STORED_AT, $user->updatedAt()->format('Y-m-d H:i:s'), 'el usuario no se volvió a guardar');
    }

    /**
     * Rehacer el hash es una mejora, no parte del login: si no se puede guardar, el error queda en el log y
     * la persona entra igual (con el hash viejo, que sigue siendo válido).
     */
    #[Test]
    public function if_the_new_hash_cannot_be_saved_the_login_still_succeeds_and_the_error_is_logged(): void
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
        $this->storeUser(hash: FakePasswordHash::oldHashOf(self::PASSWORD));
        $users->failSaves = true;

        $log = (string) tempnam(sys_get_temp_dir(), 'login-log');
        $previousLog = ini_set('error_log', $log);
        try {
            $response = $this->login(self::EMAIL, self::PASSWORD);
            $logged = (string) file_get_contents($log);
        } finally {
            ini_set('error_log', (string) $previousLog);
            unlink($log);
        }

        self::assertSame(FakeTokenGenerator::tokenFor(self::USER_ID), $response->accessToken());
        self::assertStringContainsString('la base no responde', $logged);
        self::assertSame(FakePasswordHash::oldHashOf(self::PASSWORD), $this->storedUser()->password()->value());
    }

    /** Si la sesión no se puede guardar, se pide rollback, el error sale y no se manda ninguna cookie. */
    #[Test]
    public function if_the_session_cannot_be_saved_the_transaction_is_rolled_back_and_no_cookie_is_sent(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function save(RefreshToken $refreshToken): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $this->storeUser();

        $error = $this->failureOf(self::EMAIL, self::PASSWORD);

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->cookies->sets());
    }

    /**
     * Si la cookie no se puede poner, la sesión guardada no le llegaría nunca a nadie: se borra para que no
     * quede huérfana, y el error sale.
     */
    #[Test]
    public function if_the_cookie_cannot_be_set_the_session_is_deleted_and_the_error_kept(): void
    {
        $this->cookies = new class extends CookieManagerSpy {
            public function set(string $key, string $value, array $options): void
            {
                throw new RuntimeException('las cabeceras ya se enviaron');
            }
        };
        $this->storeUser();

        $error = $this->failureOf(self::EMAIL, self::PASSWORD);

        self::assertSame('las cabeceras ya se enviaron', $error->getMessage());
        self::assertSame(0, $this->sessions->count());
    }

    private function login(string $email, string $password): LoginResponseDTO
    {
        $useCase = new Login(
            $this->users,
            new FakePasswordHash(),
            new FakeTokenGenerator(),
            $this->sessions,
            $this->transaction,
            $this->cookies,
        );

        return $useCase->login(new LoginRequestDTO($email, $password, self::USER_AGENT, self::IP));
    }

    private function failureOf(string $email, string $password): \Throwable
    {
        try {
            $this->login($email, $password);
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el login fallara');
    }

    /** @param class-string<\Throwable> $expected */
    private function loginExpecting(string $expected, string $email, string $password): void
    {
        self::assertInstanceOf($expected, $this->failureOf($email, $password));
    }

    private function assertNoSessionWasOpened(): void
    {
        self::assertSame(0, $this->sessions->count());
        self::assertSame([], $this->cookies->sets());
        self::assertSame([], $this->transaction->calls());
    }

    private function storeUser(bool $verified = true, ?string $hash = null): void
    {
        $this->users->save(User::reconstitute(
            UserId::fromString(self::USER_ID),
            UserName::fromString('Ana'),
            LastName::fromString('López'),
            Email::fromString(self::EMAIL),
            Password::create($hash ?? FakePasswordHash::currentHashOf(self::PASSWORD)),
            $verified,
            new DateTimeImmutable(self::STORED_AT),
            new DateTimeImmutable(self::STORED_AT),
        ));
    }

    private function storedUser(): User
    {
        $user = $this->users->findById(UserId::fromString(self::USER_ID));
        self::assertNotNull($user);

        return $user;
    }
}
