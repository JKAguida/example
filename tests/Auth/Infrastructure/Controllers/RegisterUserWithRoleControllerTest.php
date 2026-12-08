<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\DTO\RegisterUserRequestDTO;
use App\Auth\Application\Service\CreateUserService;
use App\Auth\Application\UseCase\RegisterUserWithRole;
use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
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
use App\Auth\Infrastructure\Controllers\RegisterUserWithRoleController;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\NotAuthorizedException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\EventDispatcherSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * `POST /auth/create-user`: un admin crea una cuenta y le da un rol. El controller es un adaptador primario:
 * comprueba que el cuerpo trae los cinco campos, arma el DTO, y le pasa al caso de uso el rol pedido y quién
 * lo pide. Ese "quién" es el id que el middleware dejó en la petición después de comprobar el access token
 * (`Request::userId()`), nunca un dato del cuerpo. No atrapa nada: si el caso de uso falla, la excepción
 * sube tal cual y la respuesta de error la arma HandlerExceptions.
 *
 * El caso de uso es el real, montado sobre los dobles en memoria. Que recibió bien los datos se comprueba
 * por su efecto (la cuenta que quedó guardada y sus roles), no porque se le haya llamado.
 */
#[CoversClass(RegisterUserWithRoleController::class)]
#[UsesClass(RegisterUserWithRole::class)]
#[UsesClass(CreateUserService::class)]
#[UsesClass(RegisterUserRequestDTO::class)]
#[UsesClass(VerifyEmailExist::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(Role::class)]
#[UsesClass(UserRegistered::class)]
#[UsesClass(NotAuthorizedException::class)]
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
final class RegisterUserWithRoleControllerTest extends TestCase
{
    private const ADMIN_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const USER_ID = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    /** Empieza y acaba en espacio: el controller la pasa tal como llegó, sin recortarla. */
    private const PASSWORD = ' una contraseña entre espacios ';

    /** La cuenta que se pide crear: cinco valores distintos, para que cruzar dos campos se note. */
    private const BODY = [
        'userName' => 'Ana María',
        'lastName' => 'Núñez',
        'email' => 'ana@example.com',
        'rawPassword' => self::PASSWORD,
        'roleType' => 'admin_role',
    ];

    private InMemoryUserRepository $users;
    private InMemoryRoleRepository $roles;
    private InMemoryUserRoleRepository $userRoles;
    private EventDispatcherSpy $events;

    /**
     * Los roles del sistema ya están guardados, como después de `seed-roles`, y hay dos personas que pueden
     * pedir: un admin (que, como todo admin, lleva también el rol base) y un usuario normal.
     */
    protected function setUp(): void
    {
        // El status es estado global del proceso: cada test parte del 200 de una petición recién llegada.
        http_response_code(200);
        $this->users = new InMemoryUserRepository();
        $this->events = new EventDispatcherSpy();
        $this->roles = new InMemoryRoleRepository();
        $this->roles->save(Role::create(RoleType::User));
        $this->roles->save(Role::create(RoleType::Admin));
        $this->userRoles = new InMemoryUserRoleRepository($this->roles);
        $this->giveRole(self::ADMIN_ID, RoleType::Admin);
        $this->giveRole(self::ADMIN_ID, RoleType::User);
        $this->giveRole(self::USER_ID, RoleType::User);
    }

    /** El status que deja el controller es estado global del proceso: no se le deja puesto a la clase siguiente. */
    protected function tearDown(): void
    {
        http_response_code(200);
    }

    /**
     * Es lo que mira el bootstrap (`instanceof`) para avisar si la ruta de este controller quedó sin el
     * middleware de autenticación.
     */
    #[Test]
    public function it_declares_that_it_requires_authentication(): void
    {
        self::assertInstanceOf(
            RequiresAuthenticationInterface::class,
            $this->controller($this->requestOf(self::ADMIN_ID, self::BODY)),
        );
    }

    #[Test]
    public function an_admin_gets_201_and_the_account_exists_with_each_field_in_its_place(): void
    {
        $envelope = $this->responseTo($this->requestOf(self::ADMIN_ID, self::BODY));

        self::assertSame(201, http_response_code());
        self::assertSame('success', $envelope['status']);
        self::assertNull($envelope['code']);
        self::assertSame('Usuario registrado, confirme su cuenta vía email.', $envelope['msg']);
        self::assertNull($envelope['data']);
        self::assertNull($envelope['metadata']);

        $account = $this->users->findByEmail(Email::create('ana@example.com'));
        self::assertNotNull($account, 'la cuenta debe existir con el email recibido');
        self::assertSame('Ana María', $account->userName()->value());
        self::assertSame('Núñez', $account->lastName()->value());
        self::assertSame(FakePasswordHash::currentHashOf(self::PASSWORD), $account->password()->value());

        // El aviso del que sale el correo de confirmación: una sola vez y para esa cuenta.
        self::assertCount(1, $this->events->dispatched());
        $event = $this->events->dispatched()[0];
        self::assertInstanceOf(UserRegistered::class, $event);
        self::assertSame($account->userId()->value(), $event->userRegisteredId()->value());
    }

    /**
     * El rol pedido llega al caso de uso: se suma al rol base que lleva toda cuenta.
     *
     * @param list<string> $expectedRoles en orden alfabético
     */
    #[Test]
    #[DataProvider('requestedRoles')]
    public function the_account_gets_the_requested_role(string $roleType, array $expectedRoles): void
    {
        $this->responseTo($this->requestOf(self::ADMIN_ID, ['roleType' => $roleType] + self::BODY));

        self::assertSame($expectedRoles, $this->rolesOfTheNewAccount());
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function requestedRoles(): iterable
    {
        yield 'el rol de admin se suma al rol base' => ['admin_role', ['admin_role', 'user_role']];
        yield 'el rol base no se repite' => ['user_role', ['user_role']];
    }

    /**
     * Quién pide es el usuario de la petición. Un usuario normal que añade al cuerpo el id de un admin
     * sigue sin poder crear cuentas: ese id no se lee.
     */
    #[Test]
    public function the_requester_is_the_user_of_the_request_whatever_id_the_body_carries(): void
    {
        $forged = ['userId' => self::ADMIN_ID, 'userRequestedId' => self::ADMIN_ID, 'id' => self::ADMIN_ID];

        $error = $this->failureOf($this->requestOf(self::USER_ID, self::BODY + $forged));

        self::assertInstanceOf(NotAuthorizedException::class, $error);
        $this->assertNoAccountWasCreated();
    }

    /** Sin try/catch en el controller: la excepción del caso de uso es la que llega al handler (400 INVALID_INPUT). */
    #[Test]
    public function a_role_that_does_not_exist_comes_out_as_the_exception_of_the_use_case(): void
    {
        $error = $this->failureOf($this->requestOf(self::ADMIN_ID, ['roleType' => 'un_rol_inventado'] + self::BODY));

        self::assertInstanceOf(InvalidInputException::class, $error);
        $this->assertNoAccountWasCreated();
    }

    /** @param ?array<string, mixed> $body */
    #[Test]
    #[DataProvider('emptyBodies')]
    public function without_a_body_it_is_rejected_naming_the_five_fields(?array $body): void
    {
        $error = $this->failureOf($this->requestOf(self::ADMIN_ID, $body));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(
            ['missingFields' => ['userName', 'lastName', 'email', 'rawPassword', 'roleType']],
            $error->context(),
        );
        $this->assertNoAccountWasCreated();
    }

    /** @return iterable<string, array{?array<string, mixed>}> */
    public static function emptyBodies(): iterable
    {
        yield 'sin cuerpo' => [null];
        yield 'un objeto JSON vacío' => [[]];
    }

    #[Test]
    #[DataProvider('requiredFields')]
    public function a_body_without_a_required_field_is_rejected_naming_that_field(string $field): void
    {
        $body = self::BODY;
        unset($body[$field]);

        $error = $this->failureOf($this->requestOf(self::ADMIN_ID, $body));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => [$field]], $error->context());
        $this->assertNoAccountWasCreated();
    }

    /** @return iterable<string, array{string}> */
    public static function requiredFields(): iterable
    {
        yield 'sin userName' => ['userName'];
        yield 'sin lastName' => ['lastName'];
        yield 'sin email' => ['email'];
        yield 'sin rawPassword' => ['rawPassword'];
        yield 'sin roleType' => ['roleType'];
    }

    /**
     * La petición tal como la deja el middleware: con el id del usuario del access token.
     *
     * @param ?array<string, mixed> $body
     */
    private function requestOf(string $requesterId, ?array $body): Request
    {
        $request = Request::reconstitute('POST', '/auth/create-user', $body, null, '203.0.113.7', null, 'Firefox');
        $request->setUserId($requesterId);

        return $request;
    }

    private function controller(Request $request): RegisterUserWithRoleController
    {
        $createUser = new CreateUserService(
            $this->users,
            $this->roles,
            $this->userRoles,
            new InMemoryVerificationTokenRepository(),
            new FakePasswordHash(),
            new VerifyEmailExist($this->users),
        );
        $registerUser = new RegisterUserWithRole(
            $createUser,
            $this->roles,
            $this->userRoles,
            $this->events,
            new TransactionManagerSpy(),
        );

        return new RegisterUserWithRoleController($registerUser, $request);
    }

    /**
     * Ejecuta el controller y devuelve el sobre JSON que envió (Response::send() lo escribe con echo).
     *
     * @return array<mixed>
     */
    private function responseTo(Request $request): array
    {
        ob_start();
        try {
            $this->controller($request)->execute();
            $sent = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $envelope = json_decode($sent, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($envelope);

        return $envelope;
    }

    /** La excepción con la que falla el controller, que además no debe haber respondido nada antes de fallar. */
    private function failureOf(Request $request): \Throwable
    {
        ob_start();
        try {
            $this->controller($request)->execute();
        } catch (\Throwable $e) {
            self::assertSame('', ob_get_contents(), 'un controller que falla no responde: la respuesta la arma el handler');

            return $e;
        } finally {
            ob_end_clean();
        }

        self::fail('Se esperaba que el controller fallara');
    }

    private function giveRole(string $userId, RoleType $type): void
    {
        $role = $this->roles->findByRoleType($type);
        self::assertNotNull($role);
        $this->userRoles->assignRoleToUser(UserId::fromString($userId), $role->roleId());
    }

    /** @return list<string> los valores de RoleType de la cuenta recién creada, en orden alfabético */
    private function rolesOfTheNewAccount(): array
    {
        $account = $this->users->findByEmail(Email::create('ana@example.com'));
        self::assertNotNull($account);
        $roles = array_map(
            static fn(Role $role): string => $role->roleType()->value,
            $this->userRoles->findByUserId($account->userId()),
        );
        sort($roles);

        return $roles;
    }

    private function assertNoAccountWasCreated(): void
    {
        self::assertNull($this->users->findByEmail(Email::create('ana@example.com')));
        self::assertSame([], $this->events->dispatched());
    }
}
