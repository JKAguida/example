<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\RegisterUserRequestDTO;
use App\Auth\Application\Service\CreateUserService;
use App\Auth\Application\UseCase\RegisterUser;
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
use App\Shared\Domain\Exception\InvalidInputException;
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
 * El registro público. La cuenta la crea CreateUserService (qué se crea lo prueba CreateUserServiceTest) y
 * este caso de uso pone lo que es suyo: la transacción y el aviso. El aviso es el evento UserRegistered,
 * del que sale el correo de confirmación, y se despacha después del commit porque un correo enviado no se
 * puede deshacer.
 */
#[CoversClass(RegisterUser::class)]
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
final class RegisterUserTest extends TestCase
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
        $this->roles = new InMemoryRoleRepository();
        $this->roles->save(Role::create(RoleType::User));
        $this->roles->save(Role::create(RoleType::Admin));
        $this->userRoles = new InMemoryUserRoleRepository($this->roles);
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();
    }

    #[Test]
    public function it_registers_the_account_inside_one_transaction(): void
    {
        $this->register();

        self::assertNotNull($this->users->findByEmail(Email::create(self::EMAIL)));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** Un solo aviso, el de la cuenta recién guardada, y cuando la transacción ya está confirmada. */
    #[Test]
    public function it_announces_the_registration_once_and_only_after_the_commit(): void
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

        $this->register();

        self::assertCount(1, $events->dispatched());
        $event = $events->dispatched()[0];
        self::assertInstanceOf(UserRegistered::class, $event);
        self::assertSame($this->storedUser()->userId()->value(), $event->userRegisteredId()->value());
        self::assertSame(self::EMAIL, $event->email()->value());
        self::assertSame(self::NAME, $event->userName()->value());
        self::assertSame(['begin', 'commit'], $events->transactionWhenDispatched);
    }

    /** Un endpoint público no tiene ningún camino que dé privilegios: los datos del registro no llevan rol. */
    #[Test]
    public function a_public_registration_gets_the_user_role_and_never_admin(): void
    {
        $this->register();

        $userId = $this->storedUser()->userId();
        self::assertTrue($this->userRoles->hasRole($userId, RoleType::User));
        self::assertFalse($this->userRoles->hasRole($userId, RoleType::Admin));
    }

    #[Test]
    public function an_email_already_registered_is_rejected_rolled_back_and_not_announced(): void
    {
        $this->register();
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();

        $error = $this->failureOfRegister(self::dto());

        self::assertInstanceOf(EmailAlreadyExistsException::class, $error);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    #[Test]
    public function invalid_data_is_rejected_rolled_back_and_not_announced(): void
    {
        $error = $this->failureOfRegister(self::dto(email: 'ana.example.com'));

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /** Si la base falla a mitad (aquí, al guardar el token), se pide rollback, el error sale y no se avisa. */
    #[Test]
    public function if_saving_fails_the_transaction_is_rolled_back_and_nothing_is_announced(): void
    {
        $this->tokens = new class extends InMemoryVerificationTokenRepository {
            public function save(VerificationToken $data): void
            {
                throw new RuntimeException('la base no responde');
            }
        };

        $error = $this->failureOfRegister(self::dto());

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /**
     * Deuda aceptada (correo síncrono dentro de la petición): si el correo no sale, la persona recibe un
     * error, pero la transacción ya está confirmada y su cuenta existe. Puede pedir que se lo reenvíen.
     */
    #[Test]
    public function if_the_announcement_fails_the_error_goes_out_and_the_account_stays_registered(): void
    {
        $this->events = new class extends EventDispatcherSpy {
            public function dispatch(DomainEventInterface $event): void
            {
                throw new RuntimeException('el servidor de correo no responde');
            }
        };

        $error = $this->failureOfRegister(self::dto());

        self::assertSame('el servidor de correo no responde', $error->getMessage());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertNotNull($this->users->findByEmail(Email::create(self::EMAIL)));
    }

    private function register(?RegisterUserRequestDTO $data = null): void
    {
        $createUser = new CreateUserService(
            $this->users,
            $this->roles,
            $this->userRoles,
            $this->tokens,
            new FakePasswordHash(),
            new VerifyEmailExist($this->users),
        );

        (new RegisterUser($createUser, $this->events, $this->transaction))->execute($data ?? self::dto());
    }

    private function failureOfRegister(RegisterUserRequestDTO $data): \Throwable
    {
        try {
            $this->register($data);
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el registro fallara');
    }

    private static function dto(string $email = self::EMAIL): RegisterUserRequestDTO
    {
        return new RegisterUserRequestDTO(self::NAME, 'Núñez', $email, 'una contraseña de ejemplo');
    }

    private function storedUser(): User
    {
        $user = $this->users->findByEmail(Email::create(self::EMAIL));
        self::assertNotNull($user);

        return $user;
    }
}
