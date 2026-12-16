<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\DTO\LoginRequestDTO;
use App\Auth\Application\DTO\LoginResponseDTO;
use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Application\UseCase\Login;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Entity\User;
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
use App\Auth\Infrastructure\Controllers\LoginController;
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Http\RunsControllers;
use Tests\Doubles\Auth\Application\Security\FakeTokenGenerator;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\CookieManagerSpy;
use Tests\Doubles\Shared\Application\Port\InMemoryAttemptLimiter;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * `POST /auth/login`. El controller es un adaptador primario: comprueba que el cuerpo trae `email` y
 * `rawPassword`, se los pasa al caso de uso junto con el navegador y la ip de la petición, y responde con el
 * access token. No atrapa nada: si el caso de uso falla, la excepción sube tal cual y la respuesta de error
 * la arma HandlerExceptions.
 *
 * El caso de uso es el real, montado sobre los dobles en memoria. Que recibió bien los datos se comprueba
 * por su efecto (la sesión que quedó guardada), no porque se le haya llamado.
 */
#[CoversClass(LoginController::class)]
#[UsesClass(Login::class)]
#[UsesClass(LoginRequestDTO::class)]
#[UsesClass(LoginResponseDTO::class)]
#[UsesClass(User::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(InvalidCredentialsException::class)]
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
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(AuthAttemptLimits::class)]
#[UsesClass(AttemptLimit::class)]
#[UsesClass(TooManyAttemptsException::class)]
final class LoginControllerTest extends TestCase
{
    use RunsControllers;

    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const EMAIL = 'ana@example.com';

    /** Empieza y acaba en espacio: el controller la pasa tal como llegó, y si la recortara el login fallaría. */
    private const PASSWORD = ' una contraseña entre espacios ';
    private const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';
    private const IP = '203.0.113.7';

    private InMemoryUserRepository $users;
    private InMemoryRefreshTokenRepository $sessions;
    private CookieManagerSpy $cookies;
    private InMemoryAttemptLimiter $limiter;

    protected function setUp(): void
    {
        // El status es estado global del proceso: cada test parte de uno que ninguna respuesta usa (599).
        $this->startCapturing();
        $this->users = new InMemoryUserRepository();
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->cookies = new CookieManagerSpy();
        $this->limiter = new InMemoryAttemptLimiter();
    }

    /** El status que deja el controller es estado global del proceso: no se le deja puesto a la clase siguiente. */
    protected function tearDown(): void
    {
        $this->stopCapturing();
    }

    #[Test]
    public function the_right_credentials_answer_200_with_the_access_token_of_that_user(): void
    {
        $this->storeUser();

        $envelope = $this->responseTo($this->request(['email' => self::EMAIL, 'rawPassword' => self::PASSWORD]));

        self::assertSame(200, http_response_code());
        self::assertSame('success', $envelope['status']);
        self::assertNull($envelope['code']);
        self::assertSame(['accessToken' => FakeTokenGenerator::tokenFor(self::USER_ID)], $envelope['data']);
        self::assertNull($envelope['metadata']);
    }

    /** El front se lo enseña tal cual al usuario. Tuvo una errata ("sessión"), corregida el 2026-12-07. */
    #[Test]
    public function the_right_credentials_answer_with_the_login_message(): void
    {
        $this->storeUser();

        $envelope = $this->responseTo($this->request(['email' => self::EMAIL, 'rawPassword' => self::PASSWORD]));

        self::assertSame('Inicio de sesión exitoso', $envelope['msg']);
    }

    /**
     * Cada dato llegó a su sitio: la sesión es del usuario de ese email, y lleva el navegador y la ip de la
     * petición (los cuatro valores son distintos, así que cruzar dos haría fallar el login o este test).
     */
    #[Test]
    public function the_session_is_stored_with_the_browser_and_the_ip_of_the_request(): void
    {
        $this->storeUser();

        $this->responseTo($this->request(['email' => self::EMAIL, 'rawPassword' => self::PASSWORD]));

        $session = $this->theOnlySession();
        self::assertSame(self::USER_ID, $session->userId()->value());
        self::assertSame(self::USER_AGENT, $session->userAgent());
        self::assertSame(self::IP, $session->ip());
    }

    /** El navegador y la ip los pone el servidor al leer la petición: el cliente no los elige desde el cuerpo. */
    #[Test]
    public function the_browser_and_the_ip_come_from_the_request_and_not_from_the_body(): void
    {
        $this->storeUser();

        $this->responseTo($this->request([
            'email' => self::EMAIL,
            'rawPassword' => self::PASSWORD,
            'userAgent' => 'un navegador inventado',
            'ip' => '198.51.100.99',
        ]));

        $session = $this->theOnlySession();
        self::assertSame(self::USER_AGENT, $session->userAgent());
        self::assertSame(self::IP, $session->ip());
    }

    /** @param ?array<string, mixed> $body */
    #[Test]
    #[DataProvider('emptyBodies')]
    public function without_a_body_it_is_rejected_naming_both_fields(?array $body): void
    {
        $this->storeUser();

        $error = $this->failureOf($this->request($body));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['email', 'rawPassword']], $error->context());
        self::assertSame(0, $this->sessions->count());
    }

    /** @return iterable<string, array{?array<string, mixed>}> */
    public static function emptyBodies(): iterable
    {
        yield 'sin cuerpo' => [null];
        yield 'un objeto JSON vacío' => [[]];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $missing
     */
    #[Test]
    #[DataProvider('bodiesWithoutAField')]
    public function a_body_without_a_required_field_is_rejected_naming_that_field(array $body, array $missing): void
    {
        $this->storeUser();

        $error = $this->failureOf($this->request($body));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => $missing], $error->context());
        self::assertSame(0, $this->sessions->count());
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function bodiesWithoutAField(): iterable
    {
        yield 'sin email' => [['rawPassword' => self::PASSWORD], ['email']];
        yield 'sin rawPassword' => [['email' => self::EMAIL], ['rawPassword']];
    }

    /** Sin try/catch en el controller: la excepción del caso de uso es la que llega al handler (401 BAD_CREDENTIALS). */
    #[Test]
    public function wrong_credentials_come_out_as_the_exception_of_the_use_case(): void
    {
        $this->storeUser();

        $error = $this->failureOf($this->request(['email' => self::EMAIL, 'rawPassword' => 'otra contraseña distinta']));

        self::assertInstanceOf(InvalidCredentialsException::class, $error);
        self::assertSame(0, $this->sessions->count());
    }

    /** Tampoco atrapa el límite de intentos (429 TOO_MANY_ATTEMPTS), que se cuenta con la ip de la petición. */
    #[Test]
    public function too_many_attempts_come_out_as_the_exception_of_the_use_case(): void
    {
        $this->storeUser();
        for ($i = 0; $i < 5; $i++) {
            $this->failureOf($this->request(['email' => self::EMAIL, 'rawPassword' => 'otra contraseña distinta']));
        }

        $error = $this->failureOf($this->request(['email' => self::EMAIL, 'rawPassword' => self::PASSWORD]));

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertSame(5, $this->limiter->attemptsOf(AuthAttemptLimits::loginByIp(self::IP)));
        self::assertSame(0, $this->sessions->count());
    }

    /**
     * Un campo que llega con otro tipo JSON (una lista o un objeto donde va un texto) es culpa del cliente:
     * 400 INVALID_INPUT, lo rechaza PayloadValidator. Hasta el 2026-12-07 pasaba la validación, el DTO pedía
     * `string` y PHP lanzaba un TypeError, que salía como 500 SERVER_ERROR con traza en el log.
     */
    #[Test]
    public function a_field_of_the_wrong_json_type_is_rejected_as_a_client_error(): void
    {
        $this->storeUser();

        $error = $this->failureOf($this->request(['email' => [self::EMAIL], 'rawPassword' => self::PASSWORD]));

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame(0, $this->sessions->count());
    }

    /** @param ?array<string, mixed> $body */
    private function request(?array $body): Request
    {
        return Request::reconstitute('POST', '/auth/login', $body, null, self::IP, null, self::USER_AGENT);
    }

    private function controller(Request $request): LoginController
    {
        $login = new Login(
            $this->users,
            new FakePasswordHash(),
            new FakeTokenGenerator(),
            $this->sessions,
            new TransactionManagerSpy(),
            $this->cookies,
            $this->limiter,
        );

        return new LoginController($login, $request);
    }

    /**
     * Ejecuta el controller y devuelve el sobre JSON que envió (Response::send() lo escribe con echo).
     *
     * @return array<mixed>
     */
    private function responseTo(Request $request): array
    {
        $this->runController($this->controller($request));

        return $this->sentJson();
    }

    /** La excepción con la que falla el controller, que además no debe haber respondido nada antes de fallar. */
    private function failureOf(Request $request): \Throwable
    {
        return $this->failureOfController($this->controller($request));
    }

    private function storeUser(): void
    {
        $this->users->save(User::reconstitute(
            UserId::fromString(self::USER_ID),
            UserName::fromString('Ana'),
            LastName::fromString('López'),
            Email::fromString(self::EMAIL),
            Password::create(FakePasswordHash::currentHashOf(self::PASSWORD)),
            true,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
    }

    /** La sesión que quedó guardada: debe ser una sola, y la cookie lleva su secreto. */
    private function theOnlySession(): RefreshToken
    {
        self::assertSame(1, $this->sessions->count());
        self::assertCount(1, $this->cookies->sets());
        $session = $this->sessions->findByTokenValue(TokenValue::fromString($this->cookies->sets()[0]['value']));
        self::assertNotNull($session, 'la cookie debe llevar el secreto de la sesión guardada');

        return $session;
    }
}
