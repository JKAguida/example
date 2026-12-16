<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\DTO\RegisterUserRequestDTO;
use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Application\Service\CreateUserService;
use App\Auth\Application\UseCase\RegisterUser;
use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Events\RegistrationAttemptedWithExistingEmail;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Domain\Service\VerifyEmailExist;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\Controllers\RegisterController;
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Http\RunsControllers;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\EventDispatcherSpy;
use Tests\Doubles\Shared\Application\Port\InMemoryAttemptLimiter;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * El adaptador HTTP del registro público (`POST /auth/register`): comprueba que el payload trae los cuatro
 * campos, llama al caso de uso y responde 201. No captura nada: los errores suben al manejador del
 * bootstrap, que es quien los traduce a una respuesta.
 *
 * El caso de uso es el de verdad, montado sobre los fakes, para ver desde fuera lo que importa: que la
 * respuesta es la misma, byte a byte, tenga o no cuenta el email.
 */
#[CoversClass(RegisterController::class)]
#[UsesClass(RegisterUser::class)]
#[UsesClass(CreateUserService::class)]
#[UsesClass(AuthAttemptLimits::class)]
#[UsesClass(AttemptLimit::class)]
#[UsesClass(TooManyAttemptsException::class)]
#[UsesClass(RegisterUserRequestDTO::class)]
#[UsesClass(VerifyEmailExist::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(Role::class)]
#[UsesClass(UserRegistered::class)]
#[UsesClass(RegistrationAttemptedWithExistingEmail::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(RawPassword::class)]
#[UsesClass(RoleId::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
final class RegisterControllerTest extends TestCase
{
    use RunsControllers;

    private const EMAIL = 'ana@example.com';
    private const IP = '203.0.113.7';
    private const FIELDS = ['userName', 'lastName', 'email', 'rawPassword'];

    private InMemoryUserRepository $users;
    private InMemoryRoleRepository $roles;
    private InMemoryUserRoleRepository $userRoles;
    private InMemoryVerificationTokenRepository $tokens;
    private TransactionManagerSpy $transaction;
    private EventDispatcherSpy $events;
    private InMemoryAttemptLimiter $limiter;

    /** Los roles del sistema ya están guardados, como después de `seed-roles`. */
    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->roles = new InMemoryRoleRepository();
        $this->roles->save(Role::create(RoleType::User));
        $this->userRoles = new InMemoryUserRoleRepository($this->roles);
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();
        $this->limiter = new InMemoryAttemptLimiter();
        $this->startCapturing();
    }

    /** El status que deja el controller es estado global del proceso: no se le deja puesto a la clase siguiente. */
    protected function tearDown(): void
    {
        $this->stopCapturing();
    }

    #[Test]
    public function a_new_email_is_registered_and_answered_with_201(): void
    {
        $response = $this->post(self::payload());

        self::assertSame(201, $response['status']);
        self::assertSame(
            [
                'status' => 'success',
                'code' => null,
                'msg' => 'Usuario registrado, confirme su cuenta vía email.',
                'data' => null,
                'metadata' => null,
            ],
            json_decode($response['output'], true),
        );
    }

    /** Cada campo del payload llega al caso de uso en su sitio. */
    #[Test]
    public function the_account_is_registered_with_the_fields_of_the_payload(): void
    {
        $this->post(self::payload());

        $stored = $this->users->findByEmail(Email::create(self::EMAIL));
        self::assertNotNull($stored);
        self::assertSame('Ana María', $stored->userName()->value());
        self::assertSame('Núñez', $stored->lastName()->value());
        self::assertSame(FakePasswordHash::currentHashOf('una contraseña de ejemplo'), $stored->password()->value());
    }

    /**
     * Lo que ve quien llama no dice si el email ya tenía cuenta: mismo estado y mismo cuerpo, byte a byte.
     * La diferencia queda dentro: la segunda vez no sale UserRegistered sino el aviso a la cuenta que ya
     * existía.
     */
    #[Test]
    public function an_email_already_registered_gets_exactly_the_same_response(): void
    {
        $forNewEmail = $this->post(self::payload());
        $forExistingEmail = $this->post(self::payload(['userName' => 'Carlos']));

        self::assertSame(201, $forExistingEmail['status']);
        self::assertSame($forNewEmail, $forExistingEmail);
        self::assertCount(2, $this->events->dispatched());
        self::assertInstanceOf(UserRegistered::class, $this->events->dispatched()[0]);
        self::assertInstanceOf(RegistrationAttemptedWithExistingEmail::class, $this->events->dispatched()[1]);
    }

    /**
     * La presencia la valida el controller, antes de llamar al caso de uso; la excepción lleva los campos
     * que faltan, que el manejador pone en `data`. No se abre ninguna transacción ni se escribe respuesta.
     *
     * @param ?array<string, mixed> $body
     * @param list<string> $missing
     */
    #[Test]
    #[DataProvider('incompletePayloads')]
    public function an_incomplete_payload_is_rejected_naming_the_missing_fields(?array $body, array $missing): void
    {
        $error = $this->failureOfPost($body);

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => $missing], $error->context());
        self::assertSame([], $this->transaction->calls());
        self::assertNull($this->users->findByEmail(Email::create(self::EMAIL)));
    }

    /** @return iterable<string, array{?array<string, mixed>, list<string>}> */
    public static function incompletePayloads(): iterable
    {
        yield 'sin cuerpo, o con uno que no es JSON' => [null, self::FIELDS];
        yield 'un objeto vacío' => [[], self::FIELDS];
        yield 'falta el email' => [self::payloadWithout('email'), ['email']];
        yield 'faltan el nombre y la contraseña' => [self::payloadWithout('userName', 'rawPassword'), ['userName', 'rawPassword']];
        yield 'el email viene en null' => [self::payload(['email' => null]), ['email']];
    }

    /**
     * Un campo que no es texto (aquí una lista) es un valor inválido del cliente: 400 INVALID_INPUT, lo
     * rechaza PayloadValidator. Hasta el 2026-12-07 salía un TypeError al armar el DTO, que el manejador no
     * conoce y respondía 500 SERVER_ERROR.
     */
    #[Test]
    public function a_field_that_is_not_text_is_a_client_error(): void
    {
        $error = $this->failureOfPost(self::payload(['userName' => ['Ana']]));

        self::assertInstanceOf(InvalidInputException::class, $error);
    }

    /** Con otra ip, o con una fija, el límite frenaría a quien no es o a todos a la vez. */
    #[Test]
    public function the_attempt_is_counted_for_the_ip_of_the_request(): void
    {
        $this->post(self::payload());

        self::assertSame(1, $this->limiter->attemptsOf(AuthAttemptLimits::emailsByIp(self::IP)));
    }

    /** El controller no captura el límite superado: del 429 se encarga el manejador. */
    #[Test]
    public function past_the_limit_the_error_goes_up_and_nothing_is_answered(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->post(self::payload());
        }

        $this->startCapturing();
        $error = $this->failureOfPost(self::payload());

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        $this->assertNothingWasSent();
    }

    /**
     * Hace la petición como la haría el bootstrap y devuelve lo que saldría por HTTP. El estado vuelve a
     * empezar en cada petición para que no se quede el de la anterior.
     *
     * @param ?array<string, mixed> $body
     * @return array{status: int|bool, output: string}
     */
    private function post(?array $body): array
    {
        $this->startCapturing();
        $this->runController($this->controller($body));

        return ['status' => http_response_code(), 'output' => $this->sentBody];
    }

    /** @param ?array<string, mixed> $body */
    private function failureOfPost(?array $body): \Throwable
    {
        return $this->failureOfController($this->controller($body));
    }

    /** @param ?array<string, mixed> $body */
    private function controller(?array $body): RegisterController
    {
        $createUser = new CreateUserService(
            $this->users,
            $this->roles,
            $this->userRoles,
            $this->tokens,
            new FakePasswordHash(),
            new VerifyEmailExist($this->users),
        );

        return new RegisterController(
            new RegisterUser($createUser, $this->users, $this->events, $this->transaction, $this->limiter),
            Request::reconstitute('POST', '/auth/register', $body, [], self::IP, null, 'PHPUnit'),
        );
    }

    /**
     * El cuerpo que manda el formulario de registro. Cada test cambia solo lo que le interesa.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private static function payload(array $changes = []): array
    {
        return array_merge(
            [
                'userName' => 'Ana María',
                'lastName' => 'Núñez',
                'email' => self::EMAIL,
                'rawPassword' => 'una contraseña de ejemplo',
            ],
            $changes,
        );
    }

    /** @return array<string, mixed> */
    private static function payloadWithout(string ...$fields): array
    {
        return array_diff_key(self::payload(), array_flip($fields));
    }
}
