<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\DTO\GetUserResponseDTO;
use App\Auth\Application\UseCase\GetUser;
use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\Controllers\GetUserController;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRoleRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;

/**
 * `GET /auth/me`. El controller no lee nada del cliente: el id del usuario es el que el middleware dejó en
 * la petición después de comprobar el access token (`Request::userId()`), y responde con su perfil. No
 * atrapa nada: si el caso de uso falla, la excepción sube tal cual y la respuesta de error la arma
 * HandlerExceptions.
 *
 * El caso de uso es el real, montado sobre los dobles en memoria.
 */
#[CoversClass(GetUserController::class)]
#[UsesClass(GetUser::class)]
#[UsesClass(GetUserResponseDTO::class)]
#[UsesClass(User::class)]
#[UsesClass(Role::class)]
#[UsesClass(InvalidTokenException::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(RoleId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
final class GetUserControllerTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const NOBODY = '019aff3e-7c3d-7e4f-8a51-6c7d8e9fa0b1';

    private InMemoryUserRepository $users;
    private InMemoryRoleRepository $roles;
    private InMemoryUserRoleRepository $userRoles;

    /** Los roles del sistema ya están guardados, como después de `seed-roles`. */
    protected function setUp(): void
    {
        // El status es estado global del proceso: cada test parte del 200 de una petición recién llegada.
        http_response_code(200);
        $this->users = new InMemoryUserRepository();
        $this->roles = new InMemoryRoleRepository();
        $this->roles->save(Role::create(RoleType::User));
        $this->roles->save(Role::create(RoleType::Admin));
        $this->userRoles = new InMemoryUserRoleRepository($this->roles);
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
        self::assertInstanceOf(RequiresAuthenticationInterface::class, $this->controller($this->requestOf(self::ANA)));
    }

    /**
     * Nombre, apellidos, email y roles, cada uno en su campo, y nada más en toda la respuesta (ni el id ni
     * el hash). El orden de los roles no es parte del contrato (el repositorio real no los ordena), así que
     * se comparan ordenados.
     */
    #[Test]
    public function it_answers_200_with_the_profile_of_the_user_of_the_request(): void
    {
        $this->storeUser(self::ANA, 'Ana María', 'Núñez', 'ana@example.com', RoleType::User, RoleType::Admin);

        $envelope = $this->responseTo($this->requestOf(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame('success', $envelope['status']);
        self::assertNull($envelope['code']);
        self::assertSame('Se ha recuperado el usuario correctamente.', $envelope['msg']);
        self::assertNull($envelope['metadata']);
        $data = $envelope['data'];
        self::assertIsArray($data);
        self::assertIsArray($data['roles']);
        sort($data['roles']);
        self::assertSame(
            [
                'userName' => 'Ana María',
                'lastName' => 'Núñez',
                'email' => 'ana@example.com',
                'roles' => ['admin_role', 'user_role'],
            ],
            $data,
        );
    }

    /**
     * El id nunca lo elige el cliente: aunque mande el de otra persona en el cuerpo y en la URL, el perfil
     * es el del usuario de la petición.
     */
    #[Test]
    public function the_profile_is_the_one_of_the_request_user_whatever_id_the_client_sends(): void
    {
        $this->storeUser(self::ANA, 'Ana María', 'Núñez', 'ana@example.com', RoleType::User);
        $this->storeUser(self::BETO, 'Beto', 'Ruiz', 'beto@example.com', RoleType::User, RoleType::Admin);
        $forged = ['userId' => self::BETO, 'id' => self::BETO];

        $envelope = $this->responseTo($this->requestOf(self::ANA, body: $forged, query: $forged));

        self::assertSame(
            ['userName' => 'Ana María', 'lastName' => 'Núñez', 'email' => 'ana@example.com', 'roles' => ['user_role']],
            $envelope['data'],
        );
    }

    /** Sin try/catch en el controller: la excepción del caso de uso es la que llega al handler (401 TOKEN_INVALID). */
    #[Test]
    public function an_id_without_account_comes_out_as_the_exception_of_the_use_case(): void
    {
        $this->storeUser(self::ANA, 'Ana María', 'Núñez', 'ana@example.com', RoleType::User);

        $error = $this->failureOf($this->requestOf(self::NOBODY));

        self::assertInstanceOf(InvalidTokenException::class, $error);
    }

    /**
     * La petición tal como la deja el middleware: con el id del usuario del access token.
     *
     * @param ?array<string, mixed> $body
     * @param ?array<string, string> $query
     */
    private function requestOf(string $userId, ?array $body = null, ?array $query = null): Request
    {
        $request = Request::reconstitute('GET', '/auth/me', $body, $query, '203.0.113.7', null, 'Firefox');
        $request->setUserId($userId);

        return $request;
    }

    private function controller(Request $request): GetUserController
    {
        return new GetUserController(new GetUser($this->users, $this->userRoles), $request);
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

    private function storeUser(string $userId, string $name, string $lastName, string $email, RoleType ...$roles): void
    {
        $id = UserId::fromString($userId);
        $this->users->save(User::reconstitute(
            $id,
            UserName::fromString($name),
            LastName::fromString($lastName),
            Email::fromString($email),
            Password::create(FakePasswordHash::currentHashOf('una contraseña de ejemplo')),
            true,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
        foreach ($roles as $type) {
            $role = $this->roles->findByRoleType($type);
            self::assertNotNull($role);
            $this->userRoles->assignRoleToUser($id, $role->roleId());
        }
    }
}
