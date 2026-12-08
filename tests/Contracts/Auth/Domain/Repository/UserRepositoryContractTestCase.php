<?php

declare(strict_types=1);

namespace Tests\Contracts\Auth\Domain\Repository;

use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de UserRepositoryInterface: lo que un caso de uso puede esperar de cualquier repositorio de
 * usuarios. Los mismos casos se ejecutan contra el adaptador de MySQL (UserRepositoryTest) y contra el fake
 * en memoria (InMemoryUserRepositoryTest). Si los dos pasan, lo que un caso de uso hace con el fake en sus
 * tests lo hace igual con MySQL, en todo lo que aquí se comprueba.
 *
 * Solo usa el puerto. Lo que hace MySQL y el fake no va en el test del adaptador.
 *
 * El nombre no termina en "Test" para que PHPUnit no la tome por una clase de tests. Los atributos de
 * cobertura van en las clases que la extienden: PHPUnit no los hereda.
 */
abstract class UserRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const RAMON = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BEGONA = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const NOBODY = '019aff3e-7c3d-7e4f-8a51-6c7d8e9fa0b1';

    /** Con la forma de un hash real de Argon2id: lleva "$", "/", "+" y "," como los que se guardan. */
    protected const HASH = '$argon2id$v=19$m=65536,t=4,p=1$OHBTR3V3RWxzbFlSOWtnbw$LBREX62o4/UCqFIIKs+a9z+uHHDyWMrXmI71SqPgwlg';
    protected const OTHER_HASH = '$2y$10$epwLBVfJezYc8ME6gEL4eOBOSJYKc9tl3BgIh/RZJKdDJJeorlNBq';

    protected UserRepositoryInterface $users;

    protected function setUp(): void
    {
        $this->users = $this->createRepository();
    }

    /** Un repositorio sin ningún usuario guardado. */
    abstract protected function createRepository(): UserRepositoryInterface;

    #[Test]
    public function it_finds_no_user_for_an_id_nobody_has(): void
    {
        $this->users->save(self::user());

        self::assertNull($this->users->findById(UserId::fromString(self::NOBODY)));
    }

    #[Test]
    public function it_finds_no_user_for_an_email_nobody_has(): void
    {
        $this->users->save(self::user());

        self::assertNull($this->users->findByEmail(Email::create('nadie@example.com')));
    }

    #[Test]
    #[DataProvider('users')]
    public function a_saved_user_comes_back_with_every_field_by_id_and_by_email(User $user): void
    {
        $this->users->save($user);

        self::assertSameUser($user, $this->users->findById($user->userId()));
        self::assertSameUser($user, $this->users->findByEmail($user->email()));
    }

    /** @return array<string, array{User}> */
    public static function users(): array
    {
        return [
            'cuenta sin confirmar' => [self::user(
                userName: 'Ana',
                lastName: 'Paz',
                email: 'ana@example.com',
                isVerified: false,
            )],
            'cuenta confirmada, con tildes, ñ y diéresis, y fechas distintas' => [self::user(
                userName: 'María José',
                lastName: 'Núñez Güemes',
                email: 'maria.jose+alta@correo.example.com',
                hash: self::OTHER_HASH,
                isVerified: true,
                createdAt: '2029-12-31 23:59:59',
                updatedAt: '2030-06-15 12:30:45',
            )],
            // 32 letras que ocupan 64 bytes: la columna tiene que medir letras, no bytes.
            'nombre y apellidos del largo máximo' => [self::user(
                userName: str_repeat('ñ', 32),
                lastName: str_repeat('Ü', 32),
            )],
        ];
    }

    /**
     * save() sirve para crear y para actualizar: lo decide el id. La segunda versión sustituye a la primera
     * en todo lo que una cuenta puede cambiar (nombre, apellidos, contraseña, confirmación y fecha de
     * modificación) y sigue siendo la misma cuenta, con el mismo email.
     */
    #[Test]
    public function saving_a_user_again_replaces_what_was_stored(): void
    {
        $this->users->save(self::user());
        $changed = self::user(
            userName: 'Ramoncín',
            lastName: 'Güemes Núñez',
            hash: self::OTHER_HASH,
            isVerified: true,
            updatedAt: '2031-07-08 09:10:11',
        );

        $this->users->save($changed);

        self::assertSameUser($changed, $this->users->findById($changed->userId()));
        self::assertSameUser($changed, $this->users->findByEmail($changed->email()));
    }

    /**
     * El email es único, y save() decide por el id si crea o actualiza: una cuenta NUEVA (otro id) con un
     * email que ya tiene otra cuenta se rechaza con EmailAlreadyExistsException, la misma excepción que
     * VerifyEmailExist, y la que ya existía queda como estaba. Así quien llama trata igual el email repetido
     * que ve antes de guardar y el que solo aparece al guardar (dos registros simultáneos).
     *
     * Hasta el 2026-12-07 el adaptador de MySQL hacía `INSERT … ON DUPLICATE KEY UPDATE`, que también salta
     * con el email único: no fallaba, y le dejaba a la cuenta existente el nombre, los apellidos, la
     * contraseña y la confirmación de la nueva. Al registro lo salvaba su transacción, no el repositorio.
     */
    #[Test]
    public function a_new_account_with_an_email_already_taken_is_rejected_and_the_existing_account_is_untouched(): void
    {
        $existing = self::user(userId: self::RAMON, email: 'ramon@example.com');
        $this->users->save($existing);
        $newcomer = self::user(
            userId: self::BEGONA,
            userName: 'Intrusa',
            lastName: 'Ajena',
            email: 'ramon@example.com',
            hash: self::OTHER_HASH,
            isVerified: true,
            createdAt: '2031-07-08 09:10:11',
            updatedAt: '2031-07-08 09:10:11',
        );

        $rejection = $this->catchFrom(fn() => $this->users->save($newcomer));

        self::assertInstanceOf(EmailAlreadyExistsException::class, $rejection, 'una cuenta nueva con un email ya registrado debe fallar');
        self::assertSameUser($existing, $this->users->findById($existing->userId()));
        self::assertSameUser($existing, $this->users->findByEmail($existing->email()));
        self::assertNull($this->users->findById($newcomer->userId()), 'la cuenta nueva no quedó guardada');
    }

    /** El camino que siguen los casos de uso: cargar, cambiar con los métodos de la entidad y guardar. */
    #[Test]
    public function what_the_entity_changed_is_stored_when_it_is_saved(): void
    {
        $this->users->save(self::user());
        $user = $this->storedUser(self::RAMON);

        $user->confirmAccount();
        $user->changePassword(Password::create(self::OTHER_HASH));
        $user->correctUserName(UserName::create('Moncho'));
        $user->correctLastNames(LastName::create('Peña'));
        $this->users->save($user);

        $stored = $this->storedUser(self::RAMON);
        self::assertTrue($stored->isVerified());
        self::assertSame(self::OTHER_HASH, $stored->password()->value());
        self::assertSame('Moncho', $stored->userName()->value());
        self::assertSame('Peña', $stored->lastName()->value());
        self::assertSame('2030-01-02 03:04:05', $stored->createdAt()->format('Y-m-d H:i:s'), 'la fecha de alta no cambia');
        self::assertSame(
            $user->updatedAt()->format('Y-m-d H:i:s'),
            $stored->updatedAt()->format('Y-m-d H:i:s'),
            'la fecha de modificación es la que puso la entidad',
        );
    }

    #[Test]
    public function it_keeps_each_user_apart(): void
    {
        $ramon = self::user(userId: self::RAMON, userName: 'Ramón', email: 'ramon@example.com');
        $begona = self::user(userId: self::BEGONA, userName: 'Begoña', email: 'begona@example.com', hash: self::OTHER_HASH, isVerified: true);
        $this->users->save($ramon);
        $this->users->save($begona);

        self::assertSameUser($ramon, $this->users->findById($ramon->userId()));
        self::assertSameUser($ramon, $this->users->findByEmail($ramon->email()));
        self::assertSameUser($begona, $this->users->findById($begona->userId()));
        self::assertSameUser($begona, $this->users->findByEmail($begona->email()));
    }

    #[Test]
    public function saving_one_user_leaves_the_others_as_they_were(): void
    {
        $ramon = self::user(userId: self::RAMON, email: 'ramon@example.com');
        $this->users->save($ramon);
        $this->users->save(self::user(userId: self::BEGONA, userName: 'Begoña', email: 'begona@example.com'));

        $this->users->save(self::user(userId: self::BEGONA, userName: 'Bego', email: 'begona@example.com', isVerified: true));

        self::assertSameUser($ramon, $this->users->findById($ramon->userId()));
    }

    /**
     * Lo guardado solo cambia con save(). Ni el objeto que se entregó para guardar ni el que se recibió al
     * buscar son "lo guardado": cambiarlos sin guardar no cambia nada. Con MySQL es obvio; el fake lo
     * consigue guardando y devolviendo copias, y si dejara de hacerlo un caso de uso que olvida save()
     * pasaría sus tests.
     */
    #[Test]
    public function nothing_changes_until_it_is_saved(): void
    {
        $handedIn = self::user();
        $this->users->save($handedIn);
        $handedIn->confirmAccount();

        $loadedById = $this->storedUser(self::RAMON);
        $loadedById->correctUserName(UserName::create('Moncho'));

        $loadedByEmail = $this->users->findByEmail($handedIn->email());
        self::assertNotNull($loadedByEmail);
        $loadedByEmail->changePassword(Password::create(self::OTHER_HASH));

        $stored = $this->storedUser(self::RAMON);
        self::assertFalse($stored->isVerified(), 'el cambio en el objeto entregado no se guardó');
        self::assertSame('Ramón', $stored->userName()->value(), 'el cambio en el objeto recibido de findById() no se guardó');
        self::assertSame(self::HASH, $stored->password()->value(), 'el cambio en el objeto recibido de findByEmail() no se guardó');
    }

    /**
     * Los eventos son del momento en que algo pasó, no del usuario guardado: uno recién registrado lleva
     * UserRegistered pendiente, y el mismo usuario leído del repositorio no. Si lo llevara, cada caso de
     * uso que lo carga podría volver a mandar el correo de confirmación.
     */
    #[Test]
    public function a_loaded_user_carries_no_pending_events(): void
    {
        $registered = User::register(
            UserId::fromString(self::RAMON),
            UserName::create('Ramón'),
            LastName::create('Núñez'),
            Email::create('ramon@example.com'),
            Password::create(self::HASH),
        );
        $this->users->save($registered);

        self::assertSame([], $this->storedUser(self::RAMON)->pullDomainEvents());
        self::assertCount(1, $registered->pullDomainEvents(), 'guardar no gasta los eventos: los recoge el caso de uso');
    }

    /**
     * Un usuario con valores fijos. Las fechas van a segundos enteros: es la precisión que comparten el
     * adaptador y el fake.
     */
    protected static function user(
        string $userId = self::RAMON,
        string $userName = 'Ramón',
        string $lastName = 'Núñez',
        string $email = 'ramon@example.com',
        string $hash = self::HASH,
        bool $isVerified = false,
        string $createdAt = '2030-01-02 03:04:05',
        string $updatedAt = '2030-01-02 03:04:05',
    ): User {
        return User::reconstitute(
            UserId::fromString($userId),
            UserName::create($userName),
            LastName::create($lastName),
            Email::create($email),
            Password::create($hash),
            $isVerified,
            new DateTimeImmutable($createdAt),
            new DateTimeImmutable($updatedAt),
        );
    }

    protected function storedUser(string $userId): User
    {
        $user = $this->users->findById(UserId::fromString($userId));
        self::assertNotNull($user, 'el usuario debería estar guardado');

        return $user;
    }

    protected static function assertSameUser(User $expected, ?User $actual): void
    {
        self::assertNotNull($actual, 'el usuario debería estar guardado');
        self::assertSame(self::fields($expected), self::fields($actual));
    }

    /** @return array<string, string|bool> todos los campos de un usuario, con las fechas al segundo */
    protected static function fields(User $user): array
    {
        return [
            'userId' => $user->userId()->value(),
            'userName' => $user->userName()->value(),
            'lastName' => $user->lastName()->value(),
            'email' => $user->email()->value(),
            'password' => $user->password()->value(),
            'isVerified' => $user->isVerified(),
            'createdAt' => $user->createdAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $user->updatedAt()->format('Y-m-d H:i:s'),
        ];
    }
}
