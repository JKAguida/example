<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\RegisterUserRequestDTO;
use App\Auth\Application\Service\CreateUserService;
use App\Auth\Application\UseCase\RegisterUserWithRole;
use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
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
use App\Shared\Domain\Event\DomainEventInterface;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\NotAuthorizedException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\EventDispatcherSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Un admin crea una cuenta y le da un rol. Es la autorización fina: el middleware ya comprobó que hay
 * sesión, y aquí se comprueba que quien pide es admin. La cuenta la crea CreateUserService (qué se crea lo
 * prueba CreateUserServiceTest), que ya le da el rol base; este caso de uso suma el rol pedido si la
 * cuenta todavía no lo tiene.
 */
#[CoversClass(RegisterUserWithRole::class)]
#[UsesClass(CreateUserService::class)]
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
final class RegisterUserWithRoleTest extends TestCase
{
    private const ADMIN_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const USER_ID = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const STRANGER_ID = '019aff3e-7c3d-7e4f-8a51-6c7d8e9fa0b1';
    private const NAME = 'Ana María';
    private const EMAIL = 'ana@example.com';

    private InMemoryUserRepository $users;
    private InMemoryRoleRepository $roles;
    private InMemoryUserRoleRepository $userRoles;
    private InMemoryVerificationTokenRepository $tokens;
    private TransactionManagerSpy $transaction;
    private EventDispatcherSpy $events;

    /** Los roles del sistema ya están guardados, como después de `seed-roles`. */
    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();
        $this->useRoles(RoleType::User, RoleType::Admin);
    }

    /** Un admin lleva también el rol de usuario: el rol pedido se suma al base, no lo sustituye. */
    #[Test]
    public function an_admin_creates_an_account_with_the_admin_role_on_top_of_the_base_role(): void
    {
        $this->createAs(self::ADMIN_ID, RoleType::Admin->value);

        self::assertSame([RoleType::Admin->value, RoleType::User->value], $this->rolesOfTheNewAccount());
    }

    /**
     * La cuenta nueva ya trae el rol base, y asignar un rol que ya se tiene es un error (la tabla real
     * rechaza la pareja repetida). Por eso se pregunta antes de asignar: pedir el rol base no lo repite.
     */
    #[Test]
    public function an_admin_creates_an_account_with_the_base_role_without_assigning_it_twice(): void
    {
        $this->createAs(self::ADMIN_ID, RoleType::User->value);

        self::assertSame([RoleType::User->value], $this->rolesOfTheNewAccount());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function it_creates_the_account_inside_one_transaction(): void
    {
        $this->createAs(self::ADMIN_ID, RoleType::Admin->value);

        self::assertNotNull($this->users->findByEmail(Email::create(self::EMAIL)));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** Un solo aviso, el de la cuenta recién guardada, y cuando la transacción ya está confirmada. */
    #[Test]
    public function it_announces_the_new_account_once_and_only_after_the_commit(): void
    {
        $events = new class($this->transaction) extends EventDispatcherSpy {
            /** @var list<string> */
            public array $transactionWhenDispatched = [];

            public function __construct(private readonly TransactionManagerSpy $transaction)
            {
            }

            public function dispatch(DomainEventInterface $event): void
            {
                $this->transactionWhenDispatched = $this->transaction->calls();
                parent::dispatch($event);
            }
        };
        $this->events = $events;

        $this->createAs(self::ADMIN_ID, RoleType::Admin->value);

        self::assertCount(1, $events->dispatched());
        $event = $events->dispatched()[0];
        self::assertInstanceOf(UserRegistered::class, $event);
        self::assertSame($this->storedUser()->userId()->value(), $event->userRegisteredId()->value());
        self::assertSame(self::EMAIL, $event->email()->value());
        self::assertSame(self::NAME, $event->userName()->value());
        self::assertSame(['begin', 'commit'], $events->transactionWhenDispatched);
    }

    #[Test]
    #[DataProvider('requestersWhoAreNotAdmin')]
    public function only_an_admin_can_create_accounts(string $requesterId): void
    {
        $error = $this->failureOfCreateAs($requesterId, RoleType::Admin->value);

        self::assertInstanceOf(NotAuthorizedException::class, $error);
        $this->assertNothingWasTouched();
    }

    /** @return iterable<string, array{string}> */
    public static function requestersWhoAreNotAdmin(): iterable
    {
        yield 'un usuario con solo el rol base' => [self::USER_ID];
        yield 'un id que no tiene ningún rol' => [self::STRANGER_ID];
    }

    /** El permiso se mira primero: quien no es admin recibe "no autorizado" aunque el rol que pide no exista. */
    #[Test]
    public function a_non_admin_is_rejected_before_the_requested_role_is_looked_at(): void
    {
        $error = $this->failureOfCreateAs(self::USER_ID, 'un_rol_inventado');

        self::assertInstanceOf(NotAuthorizedException::class, $error);
    }

    /** El rol lo escribe el cliente: si no es uno de los de RoleType, es culpa suya (400). */
    #[Test]
    #[DataProvider('rolesThatDoNotExist')]
    public function a_role_that_does_not_exist_is_rejected_as_client_input(string $roleType): void
    {
        $error = $this->failureOfCreateAs(self::ADMIN_ID, $roleType);

        self::assertInstanceOf(InvalidInputException::class, $error);
        $this->assertNothingWasTouched();
    }

    /** @return iterable<string, array{string}> */
    public static function rolesThatDoNotExist(): iterable
    {
        yield 'un rol inventado' => ['super_admin_role'];
        yield 'el nombre del caso y no su valor' => ['Admin'];
        yield 'vacío' => [''];
    }

    /** El rol es válido pero no está en la tabla (falta `seed-roles`): problema del servidor (500). */
    #[Test]
    public function a_valid_role_missing_from_the_database_fails_as_corrupted_data(): void
    {
        $this->useRoles(RoleType::Admin);

        $error = $this->failureOfCreateAs(self::ADMIN_ID, RoleType::User->value);

        self::assertInstanceOf(CorruptedPersistedDataException::class, $error);
        $this->assertNothingWasTouched();
    }

    #[Test]
    public function if_the_account_cannot_be_created_it_is_rolled_back_and_not_announced(): void
    {
        $this->createAs(self::ADMIN_ID, RoleType::Admin->value);
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();

        $error = $this->failureOfCreateAs(self::ADMIN_ID, RoleType::Admin->value);

        self::assertInstanceOf(EmailAlreadyExistsException::class, $error);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /** La cuenta y su rol van en la misma transacción: si el rol pedido no se puede asignar, se deshace todo. */
    #[Test]
    public function if_the_requested_role_cannot_be_assigned_it_is_rolled_back_and_not_announced(): void
    {
        $userRoles = new class($this->roles) extends InMemoryUserRoleRepository {
            public ?RoleId $failFor = null;

            public function assignRoleToUser(UserId $userId, RoleId $roleId): void
            {
                if ($this->failFor !== null && $this->failFor->equals($roleId)) {
                    throw new RuntimeException('la base no responde');
                }
                parent::assignRoleToUser($userId, $roleId);
            }
        };
        $this->useUserRoles($userRoles);
        $userRoles->failFor = $this->storedRole(RoleType::Admin)->roleId();

        $error = $this->failureOfCreateAs(self::ADMIN_ID, RoleType::Admin->value);

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /**
     * Deuda aceptada (correo síncrono dentro de la petición): si el correo no sale, el admin recibe un error,
     * pero la transacción ya está confirmada y la cuenta existe.
     */
    #[Test]
    public function if_the_announcement_fails_the_error_goes_out_and_the_account_stays_created(): void
    {
        $this->events = new class extends EventDispatcherSpy {
            public function dispatch(DomainEventInterface $event): void
            {
                throw new RuntimeException('el servidor de correo no responde');
            }
        };

        $error = $this->failureOfCreateAs(self::ADMIN_ID, RoleType::Admin->value);

        self::assertSame('el servidor de correo no responde', $error->getMessage());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertNotNull($this->users->findByEmail(Email::create(self::EMAIL)));
    }

    private function createAs(string $requesterId, string $roleType): void
    {
        $createUser = new CreateUserService(
            $this->users,
            $this->roles,
            $this->userRoles,
            $this->tokens,
            new FakePasswordHash(),
            new VerifyEmailExist($this->users),
        );
        $useCase = new RegisterUserWithRole(
            $createUser,
            $this->roles,
            $this->userRoles,
            $this->events,
            $this->transaction,
        );

        $useCase->execute(
            new RegisterUserRequestDTO(self::NAME, 'Núñez', self::EMAIL, 'una contraseña de ejemplo'),
            $roleType,
            $requesterId,
        );
    }

    private function failureOfCreateAs(string $requesterId, string $roleType): \Throwable
    {
        try {
            $this->createAs($requesterId, $roleType);
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que crear la cuenta fallara');
    }

    private function assertNothingWasTouched(): void
    {
        self::assertNull($this->users->findByEmail(Email::create(self::EMAIL)));
        self::assertSame([], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    private function useRoles(RoleType ...$types): void
    {
        $this->roles = new InMemoryRoleRepository();
        foreach ($types as $type) {
            $this->roles->save(Role::create($type));
        }
        $this->useUserRoles(new InMemoryUserRoleRepository($this->roles));
    }

    /** Quién pide: un admin (que, como todo admin, lleva también el rol base) y un usuario normal. */
    private function useUserRoles(InMemoryUserRoleRepository $userRoles): void
    {
        $this->userRoles = $userRoles;
        $this->giveRole(self::ADMIN_ID, RoleType::Admin);
        $this->giveRole(self::ADMIN_ID, RoleType::User);
        $this->giveRole(self::USER_ID, RoleType::User);
    }

    /** Si el rol no está guardado no se asigna: así un test puede dejar la tabla de roles incompleta. */
    private function giveRole(string $userId, RoleType $type): void
    {
        $role = $this->roles->findByRoleType($type);
        if ($role !== null) {
            $this->userRoles->assignRoleToUser(UserId::fromString($userId), $role->roleId());
        }
    }

    private function storedRole(RoleType $type): Role
    {
        $role = $this->roles->findByRoleType($type);
        self::assertNotNull($role);

        return $role;
    }

    /** @return list<string> los valores de RoleType de la cuenta recién creada, en orden alfabético */
    private function rolesOfTheNewAccount(): array
    {
        $roles = array_map(
            static fn(Role $role): string => $role->roleType()->value,
            $this->userRoles->findByUserId($this->storedUser()->userId()),
        );
        sort($roles);

        return $roles;
    }

    private function storedUser(): User
    {
        $user = $this->users->findByEmail(Email::create(self::EMAIL));
        self::assertNotNull($user);

        return $user;
    }
}
