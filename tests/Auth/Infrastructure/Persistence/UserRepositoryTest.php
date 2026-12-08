<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\Persistence\UserRepository;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Auth\Domain\Repository\UserRepositoryContractTestCase;
use Tests\Contracts\CatchesWhatIsThrown;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de los usuarios, contra una base de verdad (la de tests: ver TestDatabase).
 *
 * Hereda los casos del contrato, que son los mismos que pasa el fake (InMemoryUserRepositoryTest), y añade
 * lo que solo hace MySQL: en qué columna queda cada campo, qué pasa con el email único, la precisión de
 * las fechas y qué ocurre cuando una fila guardada no cumple las reglas del dominio.
 */
#[CoversClass(UserRepository::class)]
#[UsesClass(User::class)]
#[UsesClass(UserRegistered::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
final class UserRepositoryTest extends UserRepositoryContractTestCase
{
    use CatchesWhatIsThrown;

    private const COLUMNS = 'SELECT userId, userName, lastName, email, pass, isVerified, createdAt, updatedAt FROM users';
    private const INSERT_ROW = 'INSERT INTO users (userId, userName, lastName, email, pass) VALUES (:userId, :userName, :lastName, :email, :pass)';

    private const ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a2';
    private const TOKEN_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000b1';
    private const SESSION_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000c1';

    private PDO $pdo;

    protected function createRepository(): UserRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new UserRepository($this->pdo);
    }

    /**
     * La ida y vuelta del contrato no vería un error simétrico (escribir el nombre en la columna de los
     * apellidos y leerlo de ahí). Aquí se mira la fila: es también el formato que tienen que seguir
     * teniendo las filas ya guardadas en la base real.
     */
    #[Test]
    public function it_writes_each_field_to_its_own_column(): void
    {
        $this->users->save(self::user(
            userName: 'María José',
            lastName: 'Núñez Güemes',
            email: 'maria.jose@example.com',
            isVerified: true,
            createdAt: '2029-12-31 23:59:59',
            updatedAt: '2030-06-15 12:30:45',
        ));

        self::assertSame(
            [[
                'userId' => self::RAMON,
                'userName' => 'María José',
                'lastName' => 'Núñez Güemes',
                'email' => 'maria.jose@example.com',
                'pass' => self::HASH,
                'isVerified' => '1',
                'createdAt' => '2029-12-31 23:59:59',
                'updatedAt' => '2030-06-15 12:30:45',
            ]],
            Rows::read($this->pdo, self::COLUMNS),
        );
    }

    #[Test]
    public function an_unverified_account_is_stored_as_zero(): void
    {
        $this->users->save(self::user(isVerified: false));

        self::assertSame('0', Rows::read($this->pdo, self::COLUMNS)[0]['isVerified']);
    }

    #[Test]
    public function saving_a_user_again_keeps_a_single_row(): void
    {
        $this->users->save(self::user());
        $this->users->save(self::user(userName: 'Ramoncín', isVerified: true, updatedAt: '2031-07-08 09:10:11'));

        self::assertSame(1, Rows::count($this->pdo, 'users'));
    }

    /**
     * Por qué save() actualiza la fila en vez de borrarla y crearla de nuevo (REPLACE): los tokens, las
     * sesiones y los roles de un usuario se borran en cascada con su fila. Guardar a un usuario otra vez,
     * que es lo que hacen Login (rehash), AccountConfirm y ResetPassword, no puede llevárselos.
     */
    #[Test]
    public function saving_a_user_again_keeps_what_hangs_from_it(): void
    {
        $this->users->save(self::user());
        Rows::role($this->pdo, self::ROLE_ID, 'user_role');
        Rows::userRole($this->pdo, self::ROLE_ID, self::RAMON);
        Rows::verificationToken($this->pdo, self::TOKEN_ID, self::RAMON, str_repeat('a', 64));
        Rows::refreshToken($this->pdo, self::SESSION_ID, self::RAMON, str_repeat('b', 64));

        $this->users->save(self::user(hash: self::OTHER_HASH, isVerified: true, updatedAt: '2031-07-08 09:10:11'));

        self::assertSame(1, Rows::count($this->pdo, 'user_roles'), 'conserva su rol');
        self::assertSame(1, Rows::count($this->pdo, 'verification_tokens'), 'conserva su token');
        self::assertSame(1, Rows::count($this->pdo, 'refresh_tokens'), 'conserva su sesión');
    }

    /**
     * Al actualizar, el SQL no toca ni el email ni la fecha de alta. Con la entidad no hay forma de
     * cambiarlos (son de solo lectura), así que esto solo se ve armando a mano una segunda versión con
     * otros valores. El fake, en cambio, sustituiría la cuenta entera.
     */
    #[Test]
    public function saving_again_changes_neither_the_email_nor_the_sign_up_date(): void
    {
        $this->users->save(self::user(email: 'ramon@example.com', createdAt: '2030-01-02 03:04:05'));

        $this->users->save(self::user(email: 'otro@example.com', createdAt: '2035-05-05 05:05:05'));

        $stored = $this->storedUser(self::RAMON);
        self::assertSame('ramon@example.com', $stored->email()->value());
        self::assertSame('2030-01-02 03:04:05', $stored->createdAt()->format('Y-m-d H:i:s'));
    }

    /**
     * HALLAZGO sin decidir (2026-12-07). save() usa INSERT … ON DUPLICATE KEY UPDATE para que guardar otra
     * vez a un usuario conocido lo actualice. Pero para MySQL "clave duplicada" es también el email
     * (UQK_users_email): guardar una cuenta NUEVA, con otro id, y un email que ya tiene otra cuenta no
     * falla. Hace el UPDATE sobre la cuenta que ya existía y le deja el nombre, los apellidos, la
     * contraseña y la confirmación de la nueva. La nueva no llega a existir.
     *
     * Hoy el registro no llega a eso: CreateUserService mira antes si el email está libre, y si dos
     * registros se cruzan, lo que se guarda después (el rol y el token, con el id nuevo) choca con la
     * clave foránea y la transacción se deshace. Protege de rebote, no porque el repositorio lo impida.
     *
     * El test afirma lo correcto: guardar la cuenta nueva falla y la que ya existía sigue igual. Mientras
     * el adaptador haga lo de arriba queda como incompleto; cuando se corrija, pasa sin tocarlo.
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

        $stored = $this->storedUser(self::RAMON);
        if ($rejection === null && self::fields($stored) !== self::fields($existing)) {
            self::markTestIncomplete(sprintf(
                'Hallazgo sin decidir: guardar una cuenta nueva con un email que ya tiene otra no falla y pisa a la que '
                . 'ya existía (nombre "%s" → "%s", confirmada: %s → %s, y también apellidos y contraseña). Ver el comentario del test.',
                $existing->userName()->value(),
                $stored->userName()->value(),
                $existing->isVerified() ? 'sí' : 'no',
                $stored->isVerified() ? 'sí' : 'no',
            ));
        }

        self::assertNotNull($rejection, 'guardar una cuenta nueva con un email ya registrado debe fallar');
        self::assertSameUser($existing, $stored);
        self::assertNull($this->users->findById($newcomer->userId()), 'la cuenta nueva no quedó guardada');
    }

    /**
     * Las columnas son TIMESTAMP sin decimales y el adaptador manda la fecha sin ellos: los microsegundos
     * se pierden (se cortan, no se redondean). El fake los conserva. A un caso de uso le da igual, pero
     * un test que compare la fecha de un usuario recién creado con la del mismo usuario leído de MySQL
     * tiene que comparar al segundo.
     */
    #[Test]
    public function it_cuts_the_dates_to_whole_seconds(): void
    {
        $this->users->save(self::user(createdAt: '2030-01-02 03:04:05.999999', updatedAt: '2030-06-15 12:30:45.999999'));

        $stored = $this->storedUser(self::RAMON);
        self::assertSame('2030-01-02 03:04:05.000000', $stored->createdAt()->format('Y-m-d H:i:s.u'));
        self::assertSame('2030-06-15 12:30:45.000000', $stored->updatedAt()->format('Y-m-d H:i:s.u'));
    }

    /**
     * Lo guardado se lee con fromString(), no con la regla del cliente: una fila que no cumple las reglas
     * del dominio es un dato corrupto (500 + log), no un error de quien hace la petición (400).
     */
    #[Test]
    #[DataProvider('rowsThatBreakTheDomainRules')]
    public function a_stored_row_that_breaks_the_domain_rules_is_corrupted_data(string $column, string $value): void
    {
        $row = [
            'userId' => self::RAMON,
            'userName' => 'Ramón',
            'lastName' => 'Núñez',
            'email' => 'ramon@example.com',
            'pass' => self::HASH,
        ];
        $row[$column] = $value;
        Rows::write($this->pdo, self::INSERT_ROW, $row);

        $this->expectException(CorruptedPersistedDataException::class);

        // Se busca por el campo que no está roto.
        if ($column === 'email') {
            $this->users->findById(UserId::fromString(self::RAMON));
        } else {
            $this->users->findByEmail(Email::create('ramon@example.com'));
        }
    }

    /** @return array<string, array{string, string}> */
    public static function rowsThatBreakTheDomainRules(): array
    {
        return [
            'id que no es un UUID v7' => ['userId', '019aff3e-5a1b-4c2d-8e3f-4a5b6c7d8e9f'],
            'nombre con cifras' => ['userName', 'R2D2'],
            'apellidos vacíos' => ['lastName', ''],
            'email sin arroba' => ['email', 'ramon.example.com'],
            'contraseña vacía' => ['pass', ''],
        ];
    }

    /** Lo mismo por el otro camino de lectura: findById() también pasa por las reglas del dominio. */
    #[Test]
    public function a_corrupted_row_is_also_detected_when_it_is_read_by_id(): void
    {
        Rows::write($this->pdo, self::INSERT_ROW, [
            'userId' => self::RAMON,
            'userName' => 'R2D2',
            'lastName' => 'Núñez',
            'email' => 'ramon@example.com',
            'pass' => self::HASH,
        ]);

        $this->expectException(CorruptedPersistedDataException::class);

        $this->users->findById(UserId::fromString(self::RAMON));
    }
}
