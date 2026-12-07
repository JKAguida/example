<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\RegisterUserRequestDTO;
use App\Auth\Application\Service\CreateUserService;
use App\Auth\Application\UseCase\CreateAdminUser;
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
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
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
 * Crear el primer admin desde la terminal (`php bin/cli.php create-admin`). No comprueba quién lo pide:
 * quien puede ejecutar el CLI ya tiene acceso al servidor. La cuenta la crea CreateUserService (qué se
 * crea lo prueba CreateUserServiceTest), que le da el rol base; este caso de uso suma el rol de admin.
 */
#[CoversClass(CreateAdminUser::class)]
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
final class CreateAdminUserTest extends TestCase
{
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

    /** Un admin lleva también el rol de usuario. */
    #[Test]
    public function the_new_account_gets_the_admin_role_on_top_of_the_base_role(): void
    {
        $this->createAdmin();

        $roles = array_map(
            static fn(Role $role): string => $role->roleType()->value,
            $this->userRoles->findByUserId($this->storedUser()->userId()),
        );
        sort($roles);
        self::assertSame([RoleType::Admin->value, RoleType::User->value], $roles);
    }

    #[Test]
    public function it_creates_the_account_inside_one_transaction(): void
    {
        $this->createAdmin();

        self::assertNotNull($this->users->findByEmail(Email::create(self::EMAIL)));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /**
     * El admin también confirma su correo: sale el mismo aviso que en un registro, una sola vez y cuando
     * la transacción ya está confirmada.
     */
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

        $this->createAdmin();

        self::assertCount(1, $events->dispatched());
        $event = $events->dispatched()[0];
        self::assertInstanceOf(UserRegistered::class, $event);
        self::assertSame($this->storedUser()->userId()->value(), $event->userRegisteredId()->value());
        self::assertSame(self::EMAIL, $event->email()->value());
        self::assertSame(self::NAME, $event->userName()->value());
        self::assertSame(['begin', 'commit'], $events->transactionWhenDispatched);
    }

    /** Falta `seed-roles`: se detecta antes de abrir la transacción y no se crea nada. */
    #[Test]
    public function without_the_admin_role_stored_it_fails_as_corrupted_data_and_touches_nothing(): void
    {
        $this->useRoles(RoleType::User);

        $error = $this->failureOfCreateAdmin();

        self::assertInstanceOf(CorruptedPersistedDataException::class, $error);
        self::assertNull($this->users->findByEmail(Email::create(self::EMAIL)));
        self::assertSame([], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    #[Test]
    public function if_the_account_cannot_be_created_it_is_rolled_back_and_not_announced(): void
    {
        $this->createAdmin();
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();

        $error = $this->failureOfCreateAdmin();

        self::assertInstanceOf(EmailAlreadyExistsException::class, $error);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /** La cuenta y su rol de admin van en la misma transacción: si el rol no se puede asignar, se deshace todo. */
    #[Test]
    public function if_the_admin_role_cannot_be_assigned_it_is_rolled_back_and_not_announced(): void
    {
        $adminRoleId = $this->roles->findByRoleType(RoleType::Admin)?->roleId();
        self::assertNotNull($adminRoleId);
        $this->userRoles = new class($this->roles, $adminRoleId) extends InMemoryUserRoleRepository {
            public function __construct(InMemoryRoleRepository $roles, private readonly RoleId $failFor)
            {
                parent::__construct($roles);
            }

            public function assignRoleToUser(UserId $userId, RoleId $roleId): void
            {
                if ($this->failFor->equals($roleId)) {
                    throw new RuntimeException('la base no responde');
                }
                parent::assignRoleToUser($userId, $roleId);
            }
        };

        $error = $this->failureOfCreateAdmin();

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /**
     * Deuda aceptada (correo síncrono): si el correo no sale, el CLI muestra un error, pero la transacción
     * ya está confirmada y la cuenta existe, sin confirmar. Sin ese correo el admin no puede iniciar sesión.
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

        $error = $this->failureOfCreateAdmin();

        self::assertSame('el servidor de correo no responde', $error->getMessage());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertNotNull($this->users->findByEmail(Email::create(self::EMAIL)));
    }

    private function createAdmin(): void
    {
        $createUser = new CreateUserService(
            $this->users,
            $this->roles,
            $this->userRoles,
            $this->tokens,
            new FakePasswordHash(),
            new VerifyEmailExist($this->users),
        );
        $useCase = new CreateAdminUser(
            $createUser,
            $this->roles,
            $this->userRoles,
            $this->events,
            $this->transaction,
        );

        $useCase->execute(new RegisterUserRequestDTO(self::NAME, 'Núñez', self::EMAIL, 'una contraseña de ejemplo'));
    }

    private function failureOfCreateAdmin(): \Throwable
    {
        try {
            $this->createAdmin();
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que crear el admin fallara');
    }

    private function useRoles(RoleType ...$types): void
    {
        $this->roles = new InMemoryRoleRepository();
        foreach ($types as $type) {
            $this->roles->save(Role::create($type));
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
