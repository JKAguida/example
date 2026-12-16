<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\RegisterUserRequestDTO;
use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Application\Service\CreateUserService;
use App\Auth\Application\UseCase\RegisterUser;
use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Events\RegistrationAttemptedWithExistingEmail;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Domain\Repository\RoleRepositoryInterface;
use App\Auth\Domain\Service\VerifyEmailExist;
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
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use App\Shared\Domain\Event\DomainEventInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use ArrayObject;
use DateTimeImmutable;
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
use Tests\Doubles\Shared\Application\Port\InMemoryAttemptLimiter;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * El registro público. La cuenta la crea CreateUserService (qué se crea lo prueba CreateUserServiceTest) y
 * este caso de uso pone lo que es suyo: la transacción y el aviso. El aviso es el evento UserRegistered,
 * del que sale el correo de confirmación, y se despacha después del commit porque un correo enviado no se
 * puede deshacer.
 *
 * Es un endpoint público, así que no dice si un email ya tiene cuenta: en ese caso tampoco falla. No crea
 * nada y avisa a la cuenta que ya existía con el evento RegistrationAttemptedWithExistingEmail, del que
 * sale un correo. Quien intenta registrarse recibe la misma respuesta en los dos casos. El alta por un
 * admin y el CLI sí conservan el error (RegisterUserWithRoleTest, CreateAdminUserTest).
 *
 * También limita los intentos, por ip y por dirección, porque cada registro manda un correo. Cuenta antes de
 * mirar si el email tiene cuenta: el rechazo llega igual en los dos casos.
 */
#[CoversClass(RegisterUser::class)]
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
final class RegisterUserTest extends TestCase
{
    private const NAME = 'Ana María';
    private const EMAIL = 'ana@example.com';
    private const IP = '203.0.113.7';

    /** La cuenta que ya existía cuando alguien intenta registrarse con su email. Su nombre no es NAME. */
    private const EXISTING_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const EXISTING_NAME = 'Beatriz';
    private const EXISTING_PASSWORD = 'la contraseña de Beatriz';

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
        $this->roles->save(Role::create(RoleType::Admin));
        $this->userRoles = new InMemoryUserRoleRepository($this->roles);
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();
        $this->limiter = new InMemoryAttemptLimiter();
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

    /**
     * No falla: un error aquí le diría a cualquiera que ese email tiene cuenta. Tampoco crea nada, ni
     * cambia la cuenta que ya había.
     */
    #[Test]
    #[DataProvider('statesOfTheExistingAccount')]
    public function an_email_already_registered_does_not_fail_and_creates_nothing(bool $verified): void
    {
        $writes = $this->logWrites();
        $this->storeAccount($verified);
        $writes->exchangeArray([]);

        $this->register();

        self::assertSame([], $writes->getArrayCopy(), 'no se escribe ni usuario, ni token, ni rol');
        $stored = $this->storedUser();
        self::assertSame(self::EXISTING_ID, $stored->userId()->value());
        self::assertSame(self::EXISTING_NAME, $stored->userName()->value());
        self::assertSame(FakePasswordHash::currentHashOf(self::EXISTING_PASSWORD), $stored->password()->value());
        self::assertSame($verified, $stored->isVerified());
    }

    /**
     * El aviso va a la cuenta que ya existía, con sus datos guardados: el nombre es el suyo y no el que
     * tecleó quien intentó registrarse, que puede ser otra persona. No sale UserRegistered, que mandaría
     * un correo de confirmación con un token.
     */
    #[Test]
    #[DataProvider('statesOfTheExistingAccount')]
    public function the_attempt_is_rolled_back_and_then_announced_once_to_the_existing_account(bool $verified): void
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
        $this->storeAccount($verified);

        $this->register();

        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertCount(1, $events->dispatched());
        $event = $events->dispatched()[0];
        self::assertInstanceOf(RegistrationAttemptedWithExistingEmail::class, $event);
        self::assertSame(self::EXISTING_ID, $event->existingUserId()->value());
        self::assertSame(self::EMAIL, $event->email()->value());
        self::assertSame(self::EXISTING_NAME, $event->userName()->value());
        self::assertSame(['begin', 'rollback'], $events->transactionWhenDispatched);
    }

    /** @return iterable<string, array{bool}> */
    public static function statesOfTheExistingAccount(): iterable
    {
        yield 'cuenta confirmada' => [true];
        yield 'cuenta sin confirmar' => [false];
    }

    #[Test]
    public function the_existing_account_is_found_whatever_the_case_of_the_email(): void
    {
        $this->storeAccount();

        $this->register(self::dto(email: 'ANA@Example.COM'));

        self::assertCount(1, $this->events->dispatched());
        $event = $this->events->dispatched()[0];
        self::assertInstanceOf(RegistrationAttemptedWithExistingEmail::class, $event);
        self::assertSame(self::EXISTING_ID, $event->existingUserId()->value());
        self::assertSame(self::EMAIL, $event->email()->value());
    }

    #[Test]
    public function invalid_data_is_rejected_without_opening_a_transaction_or_announcing(): void
    {
        $error = $this->failureOfRegister(self::dto(email: 'ana.example.com'));

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame([], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /**
     * Los datos se validan antes de mirar si el email tiene cuenta. Al revés, un nombre o una contraseña
     * que no valen darían "dato inválido" con un email nuevo y "registrado" con uno que ya tiene cuenta:
     * otra forma de averiguar qué emails están registrados.
     */
    #[Test]
    #[DataProvider('invalidDataWithAValidEmail')]
    public function invalid_data_is_rejected_the_same_whether_or_not_the_email_has_an_account(
        RegisterUserRequestDTO $data,
    ): void {
        $withoutAccount = $this->failureOfRegister($data);

        $this->storeAccount();
        $this->transaction = new TransactionManagerSpy();
        $withAccount = $this->failureOfRegister($data);

        self::assertInstanceOf(InvalidInputException::class, $withoutAccount);
        self::assertInstanceOf(InvalidInputException::class, $withAccount);
        self::assertSame($withoutAccount->getMessage(), $withAccount->getMessage());
        self::assertSame([], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched(), 'ni aviso de registro ni aviso a la cuenta existente');
    }

    /** @return iterable<string, array{RegisterUserRequestDTO}> */
    public static function invalidDataWithAValidEmail(): iterable
    {
        yield 'nombre con un número' => [self::dto(userName: 'Ana3')];
        yield 'apellido de solo espacios' => [self::dto(lastName: '   ')];
        yield 'contraseña de 7 caracteres' => [self::dto(rawPassword: '1234567')];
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

    /**
     * La misma deuda en el otro camino: si el aviso a la cuenta que ya existía no sale, el error también
     * sale. Si aquí se callara, con el correo caído un email nuevo daría error y uno registrado no, y eso
     * los distinguiría.
     */
    #[Test]
    public function if_the_notice_to_the_existing_account_fails_the_error_goes_out_too(): void
    {
        $this->events = new class extends EventDispatcherSpy {
            public function dispatch(DomainEventInterface $event): void
            {
                throw new RuntimeException('el servidor de correo no responde');
            }
        };
        $this->storeAccount();

        $error = $this->failureOfRegister(self::dto());

        self::assertSame('el servidor de correo no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    /**
     * Dos registros simultáneos del mismo email: los dos pasan la comprobación de VerifyEmailExist y el
     * segundo choca al guardar con el email único. La respuesta tiene que ser la misma que con un email ya
     * registrado (no falla, no crea nada y avisa a la cuenta), o el choque delataría que el email tiene
     * cuenta. Hasta el 2026-12-07 ese choque salía como un 500.
     */
    #[Test]
    public function an_email_taken_while_registering_ends_like_an_email_already_registered(): void
    {
        $this->users = new class extends InMemoryUserRepository {
            private int $lookups = 0;

            /** La primera búsqueda es la de VerifyEmailExist, que llega antes que el otro registro. */
            public function findByEmail(Email $email): ?User
            {
                return ++$this->lookups === 1 ? null : parent::findByEmail($email);
            }
        };
        $this->storeAccount();

        $this->register();

        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertCount(1, $this->events->dispatched());
        $event = $this->events->dispatched()[0];
        self::assertInstanceOf(RegistrationAttemptedWithExistingEmail::class, $event);
        self::assertSame(self::EXISTING_ID, $event->existingUserId()->value());
        self::assertSame(self::EXISTING_NAME, $this->storedUser()->userName()->value(), 'la cuenta que ya existía no cambia');
    }

    /**
     * Entre que el alta ve que el email tiene cuenta y que se busca esa cuenta para avisarle, la cuenta
     * puede haber desaparecido. No queda nadie a quien avisar: termina sin error y sin aviso.
     */
    #[Test]
    public function if_the_existing_account_is_gone_when_it_is_looked_up_it_ends_quietly(): void
    {
        $this->users = new class extends InMemoryUserRepository {
            private int $lookups = 0;

            /** La primera búsqueda es la del alta, que encuentra la cuenta; en la siguiente ya no está. */
            public function findByEmail(Email $email): ?User
            {
                return ++$this->lookups === 1 ? parent::findByEmail($email) : null;
            }
        };
        $this->storeAccount();

        $this->register();

        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /**
     * Tres registros por dirección cada media hora. Si el rechazo llegara antes o después según haya cuenta,
     * bastaría con contar respuestas para saber qué emails están registrados.
     */
    #[Test]
    public function the_fourth_attempt_with_an_address_is_rejected_the_same_with_and_without_an_account(): void
    {
        $withoutAccount = $this->outcomesOfRegistering(5);

        $this->setUp();
        $this->storeAccount();
        $withAccount = $this->outcomesOfRegistering(5);

        self::assertSame(
            ['registrado', 'registrado', 'registrado', 'registro: email', 'registro: email'],
            $withoutAccount,
        );
        self::assertSame($withoutAccount, $withAccount);
    }

    /** Ni cuenta, ni transacción, ni evento (del que saldría un correo). */
    #[Test]
    #[DataProvider('exhaustedLimits')]
    public function past_a_limit_nothing_is_created_or_announced(AttemptLimit $limit): void
    {
        $writes = $this->logWrites();
        $this->exhaust($limit);

        $error = $this->failureOfRegister(self::dto());

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertSame([], $writes->getArrayCopy());
        self::assertSame([], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /** @return iterable<string, array{AttemptLimit}> */
    public static function exhaustedLimits(): iterable
    {
        yield 'el de la ip' => [AuthAttemptLimits::emailsByIp(self::IP)];
        yield 'el de la dirección' => [AuthAttemptLimits::registrationByEmail(Email::create(self::EMAIL))];
    }

    /** Cambiar de dirección no evita el límite: cada registro manda un correo a alguien. */
    #[Test]
    public function one_ip_registers_ten_addresses_and_not_an_eleventh(): void
    {
        foreach (range(1, 10) as $i) {
            $this->register(self::dto(email: "persona$i@example.com"));
        }

        $error = $this->failureOfRegister(self::dto());

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertCount(10, $this->events->dispatched());
        self::assertNull($this->users->findByEmail(Email::create(self::EMAIL)));
    }

    /** Si contara, una ip ya bloqueada podría seguir gastando el cupo de direcciones ajenas. */
    #[Test]
    public function a_blocked_ip_does_not_use_up_the_attempts_of_the_address(): void
    {
        $this->exhaust(AuthAttemptLimits::emailsByIp(self::IP));

        $this->failureOfRegister(self::dto());

        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::registrationByEmail(Email::create(self::EMAIL))));
    }

    /** Dentro de la transacción, el rollback de un email que ya tiene cuenta desharía la cuenta de intentos. */
    #[Test]
    public function the_attempt_is_counted_before_opening_the_transaction(): void
    {
        $limiter = new class($this->transaction) extends InMemoryAttemptLimiter {
            /** @var ?list<string> null si no se contó nada */
            public ?array $transactionWhenCounted = null;

            public function __construct(private readonly TransactionManagerSpy $transaction)
            {
            }

            public function hit(AttemptLimit ...$limits): void
            {
                $this->transactionWhenCounted = $this->transaction->calls();
                parent::hit(...$limits);
            }
        };
        $this->limiter = $limiter;

        $this->register();

        self::assertSame([], $limiter->transactionWhenCounted);
    }

    /** Buscar la cuenta antes de rechazar haría que el tiempo del 429 dependiera de si existe. */
    #[Test]
    public function past_the_limit_the_account_is_not_even_looked_up(): void
    {
        $this->users = new class extends InMemoryUserRepository {
            public function findByEmail(Email $email): ?User
            {
                throw new RuntimeException('se buscó la cuenta');
            }
        };
        $this->exhaust(AuthAttemptLimits::registrationByEmail(Email::create(self::EMAIL)));

        self::assertInstanceOf(TooManyAttemptsException::class, $this->failureOfRegister(self::dto()));
    }

    /** Equivocarse al rellenar el formulario no manda ningún correo: no gasta cupo. */
    #[Test]
    #[DataProvider('invalidDataWithAValidEmail')]
    #[DataProvider('invalidEmail')]
    public function invalid_data_does_not_count_as_an_attempt(RegisterUserRequestDTO $data): void
    {
        $error = $this->failureOfRegister($data);

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::emailsByIp(self::IP)));
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::registrationByEmail(Email::create(self::EMAIL))));
    }

    /** @return iterable<string, array{RegisterUserRequestDTO}> */
    public static function invalidEmail(): iterable
    {
        yield 'email sin arroba' => [self::dto(email: 'ana.example.com')];
    }

    /**
     * El caso de uso valida lo mismo que CreateUserService, y en el mismo orden: con varios campos mal, el
     * error es el que ya daba el alta.
     */
    #[Test]
    #[DataProvider('severalInvalidFields')]
    public function with_several_invalid_fields_the_error_is_the_one_of_the_account_creation(
        RegisterUserRequestDTO $data,
    ): void {
        $expected = null;
        try {
            $this->createUserService()->execute($data);
        } catch (InvalidInputException $e) {
            $expected = $e->getMessage();
        }

        self::assertNotNull($expected);
        self::assertSame($expected, $this->failureOfRegister($data)->getMessage());
    }

    /** @return iterable<string, array{RegisterUserRequestDTO}> */
    public static function severalInvalidFields(): iterable
    {
        yield 'nombre y apellido' => [self::dto(userName: 'A', lastName: 'B')];
        yield 'apellido y email' => [self::dto(lastName: 'B', email: 'ana.example.com')];
        yield 'email y contraseña' => [self::dto(email: 'ana.example.com', rawPassword: '1234567')];
    }

    private function register(?RegisterUserRequestDTO $data = null): void
    {
        (new RegisterUser($this->createUserService(), $this->users, $this->events, $this->transaction, $this->limiter))
            ->execute($data ?? self::dto(), self::IP);
    }

    private function createUserService(): CreateUserService
    {
        return new CreateUserService(
            $this->users,
            $this->roles,
            $this->userRoles,
            $this->tokens,
            new FakePasswordHash(),
            new VerifyEmailExist($this->users),
        );
    }

    /** Gasta los intentos de ese límite: el siguiente ya no cabe. */
    private function exhaust(AttemptLimit $limit): void
    {
        for ($i = 0; $i < $limit->maxAttempts(); $i++) {
            $this->limiter->hit($limit);
        }
    }

    /**
     * Lo que ve quien se registra varias veces seguidas con el mismo email.
     *
     * @return list<string> "registrado" o el nombre del límite superado, en orden
     */
    private function outcomesOfRegistering(int $times): array
    {
        $outcomes = [];
        for ($i = 0; $i < $times; $i++) {
            try {
                $this->register();
                $outcomes[] = 'registrado';
            } catch (TooManyAttemptsException $e) {
                $outcomes[] = str_replace('Límite de intentos superado: ', '', $e->getMessage());
            }
        }

        return $outcomes;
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

    /** Los datos que teclea quien se registra. Cada test cambia solo el campo que le interesa. */
    private static function dto(
        string $userName = self::NAME,
        string $lastName = 'Núñez',
        string $email = self::EMAIL,
        string $rawPassword = 'una contraseña de ejemplo',
    ): RegisterUserRequestDTO {
        return new RegisterUserRequestDTO($userName, $lastName, $email, $rawPassword);
    }

    private function storedUser(): User
    {
        $user = $this->users->findByEmail(Email::create(self::EMAIL));
        self::assertNotNull($user);

        return $user;
    }

    /** Una cuenta que ya estaba guardada con EMAIL y su rol base. Es de otra persona: no se llama NAME. */
    private function storeAccount(bool $verified = true): void
    {
        $userId = UserId::fromString(self::EXISTING_ID);
        $this->users->save(User::reconstitute(
            $userId,
            UserName::fromString(self::EXISTING_NAME),
            LastName::fromString('Ortega'),
            Email::fromString(self::EMAIL),
            Password::create(FakePasswordHash::currentHashOf(self::EXISTING_PASSWORD)),
            $verified,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
        $baseRole = $this->roles->findByRoleType(RoleType::User);
        self::assertNotNull($baseRole);
        $this->userRoles->assignRoleToUser($userId, $baseRole->roleId());
    }

    /**
     * Cambia los repositorios de usuarios, tokens y roles de usuario por otros que funcionan igual y además
     * anotan cada escritura en la lista que devuelve. Hace falta para afirmar que no se creó nada: los
     * fakes no dejan contar lo guardado, y findByEmail() devuelve la primera cuenta con ese email, así que
     * una segunda cuenta no se vería.
     *
     * @return ArrayObject<int, string>
     */
    private function logWrites(): ArrayObject
    {
        /** @var ArrayObject<int, string> $log */
        $log = new ArrayObject();

        $this->users = new class($log) extends InMemoryUserRepository {
            /** @param ArrayObject<int, string> $log */
            public function __construct(private readonly ArrayObject $log)
            {
            }

            public function save(User $user): void
            {
                $this->log->append('usuario guardado');
                parent::save($user);
            }
        };

        $this->tokens = new class($log) extends InMemoryVerificationTokenRepository {
            /** @param ArrayObject<int, string> $log */
            public function __construct(private readonly ArrayObject $log)
            {
            }

            public function save(VerificationToken $data): void
            {
                $this->log->append('token guardado');
                parent::save($data);
            }

            public function delete(TokenId $id): void
            {
                $this->log->append('token borrado');
                parent::delete($id);
            }

            public function deleteAllByTokenType(UserId $userId, TokenType $tokenType): void
            {
                $this->log->append('tokens borrados');
                parent::deleteAllByTokenType($userId, $tokenType);
            }
        };

        $this->userRoles = new class($this->roles, $log) extends InMemoryUserRoleRepository {
            /** @param ArrayObject<int, string> $log */
            public function __construct(RoleRepositoryInterface $roles, private readonly ArrayObject $log)
            {
                parent::__construct($roles);
            }

            public function assignRoleToUser(UserId $userId, RoleId $roleId): void
            {
                $this->log->append('rol asignado');
                parent::assignRoleToUser($userId, $roleId);
            }

            public function removeRole(UserId $userId, RoleId $roleId): void
            {
                $this->log->append('rol quitado');
                parent::removeRole($userId, $roleId);
            }
        };

        return $log;
    }
}
