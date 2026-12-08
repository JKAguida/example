<?php

declare(strict_types=1);

namespace Tests\Auth\Application\Service;

use App\Auth\Application\DTO\RegisterUserRequestDTO;
use App\Auth\Application\Service\CreateUserService;
use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
use App\Auth\Domain\Service\VerifyEmailExist;
use App\Auth\Domain\Service\PasswordHashInterface;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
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

/**
 * Crear una cuenta: la parte que comparten el registro público, el alta por un admin y el CLI. Deja al
 * usuario sin confirmar, con la contraseña hasheada, su token de confirmación y el rol base.
 *
 * No abre la transacción ni despacha eventos: devuelve el usuario con su evento pendiente, y de eso se
 * encarga quien lo llama. Por eso aquí los fallos solo comprueban qué excepción sale. Que no quede nada
 * guardado lo garantiza la transacción de quien llama (ver RegisterUserTest), y el fake no deshace nada.
 */
#[CoversClass(CreateUserService::class)]
#[UsesClass(RegisterUserRequestDTO::class)]
#[UsesClass(VerifyEmailExist::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(Role::class)]
#[UsesClass(UserRegistered::class)]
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
final class CreateUserServiceTest extends TestCase
{
    private const NAME = 'Ana María';
    private const LAST_NAME = 'Núñez';
    private const EMAIL = 'ana@example.com';
    private const PASSWORD = 'una contraseña de ejemplo';

    private InMemoryUserRepository $users;
    private InMemoryRoleRepository $roles;
    private InMemoryUserRoleRepository $userRoles;
    private InMemoryVerificationTokenRepository $tokens;

    /** Los roles del sistema ya están guardados, como después de `seed-roles`. */
    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->useRoles(Role::create(RoleType::User), Role::create(RoleType::Admin));
    }

    #[Test]
    public function it_stores_the_new_user_with_the_given_data_and_unverified(): void
    {
        $returned = $this->create();

        $stored = $this->storedUser();
        self::assertSame($returned->userId()->value(), $stored->userId()->value());
        self::assertSame(self::NAME, $stored->userName()->value());
        self::assertSame(self::LAST_NAME, $stored->lastName()->value());
        self::assertSame(self::EMAIL, $stored->email()->value());
        self::assertFalse($stored->isVerified(), 'la cuenta nace sin confirmar');
    }

    #[Test]
    public function the_password_is_stored_hashed_never_as_written(): void
    {
        $this->create();

        self::assertSame(FakePasswordHash::currentHashOf(self::PASSWORD), $this->storedUser()->password()->value());
    }

    /** De este token sale el enlace del correo de confirmación. */
    #[Test]
    public function it_creates_an_email_confirmation_token_for_the_new_user(): void
    {
        $user = $this->create();

        self::assertNotNull($this->tokens->findByTokenTypeAndUserId(TokenType::EmailConfirmation, $user->userId()));
    }

    /** Todo usuario tiene el rol base, y por este camino no recibe ningún otro. */
    #[Test]
    public function the_new_user_gets_the_base_role_and_only_that_one(): void
    {
        $user = $this->create();

        $types = array_map(
            static fn(Role $role): RoleType => $role->roleType(),
            $this->userRoles->findByUserId($user->userId()),
        );
        self::assertSame([RoleType::User], $types);
    }

    /** No lo despacha: quien llama lo hace después de su commit. */
    #[Test]
    public function it_returns_the_user_with_its_registration_event_still_pending(): void
    {
        $user = $this->create();

        $events = $user->pullDomainEvents();
        self::assertCount(1, $events);
        $event = $events[0];
        self::assertInstanceOf(UserRegistered::class, $event);
        self::assertSame($user->userId()->value(), $event->userRegisteredId()->value());
        self::assertSame(self::EMAIL, $event->email()->value());
        self::assertSame(self::NAME, $event->userName()->value());
    }

    #[Test]
    #[DataProvider('emailsOfTheExistingAccount')]
    public function an_email_already_registered_is_rejected(string $email): void
    {
        $this->create();

        $this->createExpecting(EmailAlreadyExistsException::class, self::dto(email: $email));
    }

    /**
     * El hash de la contraseña se calcula también cuando el email ya tiene cuenta, y antes de mirarlo. Es lo
     * que más tarda (Argon2id, unos 160 ms): hasta el 2026-12-07 ese camino se lo saltaba y respondía unas 60
     * veces más rápido, y el tiempo de respuesta del registro decía si un email estaba registrado.
     */
    #[Test]
    public function the_password_is_hashed_even_when_the_email_already_has_an_account(): void
    {
        $this->create();
        // FakePasswordHash, contando cuántas contraseñas hashea.
        $hasher = new class implements PasswordHashInterface {
            public int $hashes = 0;

            public function hash(RawPassword $rawPassword): Password
            {
                $this->hashes++;

                return (new FakePasswordHash())->hash($rawPassword);
            }

            public function verify(RawPassword $rawPassword, Password $passwordHashed): bool
            {
                return (new FakePasswordHash())->verify($rawPassword, $passwordHashed);
            }

            public function needsRehash(Password $passwordHashed): bool
            {
                return (new FakePasswordHash())->needsRehash($passwordHashed);
            }
        };

        $this->createExpecting(EmailAlreadyExistsException::class, self::dto(), $hasher);

        self::assertSame(1, $hasher->hashes);
    }

    /** @return iterable<string, array{string}> */
    public static function emailsOfTheExistingAccount(): iterable
    {
        yield 'el mismo email' => [self::EMAIL];
        yield 'el mismo email en mayúsculas' => ['ANA@EXAMPLE.COM'];
    }

    /** Lo escribe el cliente, así que es culpa suya (400) y no dato corrupto. La regla de cada campo la prueba su value object. */
    #[Test]
    #[DataProvider('invalidData')]
    public function invalid_data_is_rejected_as_client_input(RegisterUserRequestDTO $data): void
    {
        $this->createExpecting(InvalidInputException::class, $data);
    }

    /** @return iterable<string, array{RegisterUserRequestDTO}> */
    public static function invalidData(): iterable
    {
        yield 'nombre con un número' => [self::dto(userName: 'Ana3')];
        yield 'apellido de solo espacios' => [self::dto(lastName: '   ')];
        yield 'email sin arroba' => [self::dto(email: 'ana.example.com')];
        yield 'contraseña de 7 caracteres' => [self::dto(rawPassword: '1234567')];
    }

    /** Sin `seed-roles` no hay rol base que asignar: es un problema del servidor (500), no del cliente. */
    #[Test]
    public function without_the_base_role_stored_it_fails_as_corrupted_data(): void
    {
        $this->useRoles(Role::create(RoleType::Admin));

        $this->createExpecting(CorruptedPersistedDataException::class, self::dto());
    }

    private function create(?RegisterUserRequestDTO $data = null, ?PasswordHashInterface $hasher = null): User
    {
        $service = new CreateUserService(
            $this->users,
            $this->roles,
            $this->userRoles,
            $this->tokens,
            $hasher ?? new FakePasswordHash(),
            new VerifyEmailExist($this->users),
        );

        return $service->execute($data ?? self::dto());
    }

    /** @param class-string<\Throwable> $expected */
    private function createExpecting(string $expected, RegisterUserRequestDTO $data, ?PasswordHashInterface $hasher = null): void
    {
        try {
            $this->create($data, $hasher);
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e);

            return;
        }

        self::fail("Se esperaba $expected");
    }

    /** Los datos de una persona que se registra. Cada test cambia solo el campo que le interesa. */
    private static function dto(
        string $userName = self::NAME,
        string $lastName = self::LAST_NAME,
        string $email = self::EMAIL,
        string $rawPassword = self::PASSWORD,
    ): RegisterUserRequestDTO {
        return new RegisterUserRequestDTO($userName, $lastName, $email, $rawPassword);
    }

    private function useRoles(Role ...$roles): void
    {
        $this->roles = new InMemoryRoleRepository();
        foreach ($roles as $role) {
            $this->roles->save($role);
        }
        $this->userRoles = new InMemoryUserRoleRepository($this->roles);
    }

    private function storedUser(): User
    {
        $user = $this->users->findByEmail(Email::create(self::EMAIL));
        self::assertNotNull($user);

        return $user;
    }
}
