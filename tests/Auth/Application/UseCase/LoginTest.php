<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\LoginRequestDTO;
use App\Auth\Application\DTO\LoginResponseDTO;
use App\Auth\Application\Security\AuthAttemptLimits;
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
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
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
use Tests\Doubles\Shared\Application\Port\InMemoryAttemptLimiter;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Iniciar sesión: la cuenta debe existir, estar confirmada y la contraseña coincidir. Entonces se abre una
 * sesión (refresh token guardado y en una cookie httpOnly) y se devuelve un access token. Si el hash
 * guardado es de un algoritmo anterior, se rehace sin que el usuario lo note.
 *
 * Los intentos se limitan por email + ip (5), por ip (30) y por email (50), y se cuentan antes de mirar la cuenta.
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
#[UsesClass(AuthAttemptLimits::class)]
#[UsesClass(AttemptLimit::class)]
#[UsesClass(TooManyAttemptsException::class)]
final class LoginTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const EMAIL = 'ana@example.com';
    private const PASSWORD = 'una contraseña de ejemplo';
    private const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';
    private const IP = '203.0.113.7';
    private const OTHER_IP = '198.51.100.20';
    private const WRONG_PASSWORD = 'otra contraseña distinta';
    private const STORED_AT = '2026-12-01 10:00:00';

    private InMemoryUserRepository $users;
    private InMemoryRefreshTokenRepository $sessions;
    private TransactionManagerSpy $transaction;
    private CookieManagerSpy $cookies;
    private InMemoryAttemptLimiter $limiter;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->cookies = new CookieManagerSpy();
        $this->limiter = new InMemoryAttemptLimiter();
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

    /** Con el límite superado ni la contraseña correcta entra: si entrara, el límite no frenaría a quien las va probando. */
    #[Test]
    public function after_five_wrong_passwords_even_the_right_one_is_rejected(): void
    {
        $this->storeUser();
        $this->failTimes(5, self::EMAIL);

        $error = $this->failureOf(self::EMAIL, self::PASSWORD);

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertGreaterThan(14 * 60, $error->retryAfterSeconds());
        self::assertLessThanOrEqual(15 * 60, $error->retryAfterSeconds());
        $this->assertNoSessionWasOpened();
    }

    /** Si solo se limitaran las cuentas que existen, el 429 diría qué emails están registrados. */
    #[Test]
    public function an_unknown_email_is_limited_in_exactly_the_same_way(): void
    {
        $this->storeUser();

        $known = [];
        $unknown = [];
        for ($i = 0; $i < 7; $i++) {
            $known[] = $this->failureOf(self::EMAIL, self::WRONG_PASSWORD);
            $unknown[] = $this->failureOf('nadie@example.com', self::WRONG_PASSWORD);
        }

        $describe = static fn (\Throwable $e): string => $e::class.': '.$e->getMessage();
        self::assertSame(array_map($describe, $known), array_map($describe, $unknown));
        self::assertInstanceOf(InvalidCredentialsException::class, $unknown[4]);
        self::assertInstanceOf(TooManyAttemptsException::class, $unknown[5]);
    }

    /** Contar después dejaría pasar de más a varias peticiones a la vez: todas mirarían la contraseña antes de sumar. */
    #[Test]
    public function the_attempt_is_counted_before_looking_for_the_account(): void
    {
        $this->users = new class extends InMemoryUserRepository {
            public function findByEmail(Email $email): ?User
            {
                throw new RuntimeException('la base no responde');
            }
        };

        $this->loginExpecting(RuntimeException::class, self::EMAIL, self::PASSWORD);

        $this->assertAttempts(emailAndIp: 1, ip: 1, email: 1);
    }

    #[Test]
    public function when_the_window_passes_the_right_password_works_again(): void
    {
        $this->storeUser();
        $this->failTimes(6, self::EMAIL);

        $this->limiter->expireAll();

        self::assertSame(
            FakeTokenGenerator::tokenFor(self::USER_ID),
            $this->login(self::EMAIL, self::PASSWORD)->accessToken(),
        );
    }

    /** Quien prueba contraseñas desde otra red no deja fuera al dueño de la cuenta. */
    #[Test]
    public function the_owner_can_still_log_in_from_another_ip(): void
    {
        $this->storeUser();
        $this->failTimes(20, self::EMAIL);

        $this->login(self::EMAIL, self::PASSWORD, self::OTHER_IP);

        self::assertSame(1, $this->sessions->count());
    }

    #[Test]
    public function changing_the_case_of_the_email_does_not_dodge_the_limit(): void
    {
        $this->storeUser();
        $this->failTimes(5, self::EMAIL);

        $this->loginExpecting(TooManyAttemptsException::class, 'ANA@Example.com', self::PASSWORD);
    }

    /** Una contraseña común probada contra muchas cuentas no supera nunca el límite de email + ip. */
    #[Test]
    public function an_ip_that_tries_many_accounts_is_limited(): void
    {
        $this->storeUser();
        for ($i = 1; $i <= 30; $i++) {
            $this->loginExpecting(InvalidCredentialsException::class, "persona{$i}@example.com", self::WRONG_PASSWORD);
        }

        $error = $this->failureOf(self::EMAIL, self::PASSWORD);

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertStringContainsString('login: ip', $error->getMessage());
        // La ip bloqueada no gasta el cupo de la cuenta
        $this->assertAttempts(emailAndIp: 1, ip: 31, email: 0);
    }

    /** Muchas ips contra una sola cuenta: ninguna llega a su propio límite, pero la cuenta sí. */
    #[Test]
    public function an_account_attacked_from_many_ips_is_limited(): void
    {
        $this->storeUser();
        for ($i = 1; $i <= 50; $i++) {
            $this->loginExpecting(InvalidCredentialsException::class, self::EMAIL, self::WRONG_PASSWORD, "198.51.100.{$i}");
        }

        $error = $this->failureOf(self::EMAIL, self::PASSWORD);

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertStringContainsString('login: email', $error->getMessage());
        self::assertStringNotContainsString('+ ip', $error->getMessage());
        $this->assertNoSessionWasOpened();
    }

    /** Si sumaran, una sola ip insistiendo agotaría el cupo de la cuenta y dejaría fuera a su dueño. */
    #[Test]
    public function attempts_over_the_email_and_ip_limit_do_not_count_for_the_ip_nor_for_the_account(): void
    {
        $this->storeUser();

        $this->failTimes(8, self::EMAIL);

        $this->assertAttempts(emailAndIp: 8, ip: 5, email: 5);
    }

    /**
     * Acertar borra solo el contador de esa persona desde esa red. Si borrara el de la ip, quien tenga una cuenta
     * propia entraría en ella cada 29 intentos para seguir probando las ajenas.
     */
    #[Test]
    public function the_right_password_clears_only_the_email_and_ip_counter(): void
    {
        $this->storeUser();
        $this->failTimes(4, self::EMAIL);

        $this->login(self::EMAIL, self::PASSWORD);

        $this->assertAttempts(emailAndIp: 0, ip: 5, email: 5);
    }

    /** Ha demostrado que es su cuenta: al volver de confirmarla no debe encontrarse con el cupo gastado. */
    #[Test]
    public function the_right_password_clears_the_counter_even_if_the_account_is_not_confirmed(): void
    {
        $this->storeUser(verified: false);
        $this->failTimes(4, self::EMAIL);

        $this->loginExpecting(AccountNotVerifiedException::class, self::EMAIL, self::PASSWORD);

        $this->assertAttempts(emailAndIp: 0, ip: 5, email: 5);
    }

    /** Una errata al escribir el email no es un intento de adivinar nada: no gasta cupo. */
    #[Test]
    public function a_malformed_email_does_not_count_as_an_attempt(): void
    {
        $this->loginExpecting(InvalidInputException::class, 'ana.example.com', self::PASSWORD);

        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::loginByIp(self::IP)));
    }

    private function login(string $email, string $password, string $ip = self::IP): LoginResponseDTO
    {
        $useCase = new Login(
            $this->users,
            new FakePasswordHash(),
            new FakeTokenGenerator(),
            $this->sessions,
            $this->transaction,
            $this->cookies,
            $this->limiter,
        );

        return $useCase->login(new LoginRequestDTO($email, $password, self::USER_AGENT, $ip));
    }

    private function failureOf(string $email, string $password, string $ip = self::IP): \Throwable
    {
        try {
            $this->login($email, $password, $ip);
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el login fallara');
    }

    /** @param class-string<\Throwable> $expected */
    private function loginExpecting(string $expected, string $email, string $password, string $ip = self::IP): void
    {
        self::assertInstanceOf($expected, $this->failureOf($email, $password, $ip));
    }

    /** Falla la contraseña esas veces seguidas, sin mirar con qué error. */
    private function failTimes(int $times, string $email): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->failureOf($email, self::WRONG_PASSWORD);
        }
    }

    /** Los tres contadores de EMAIL desde IP. */
    private function assertAttempts(int $emailAndIp, int $ip, int $email): void
    {
        $address = Email::create(self::EMAIL);
        self::assertSame(
            ['email + ip' => $emailAndIp, 'ip' => $ip, 'email' => $email],
            [
                'email + ip' => $this->limiter->attemptsOf(AuthAttemptLimits::loginByEmailAndIp($address, self::IP)),
                'ip' => $this->limiter->attemptsOf(AuthAttemptLimits::loginByIp(self::IP)),
                'email' => $this->limiter->attemptsOf(AuthAttemptLimits::loginByEmail($address)),
            ],
        );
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
