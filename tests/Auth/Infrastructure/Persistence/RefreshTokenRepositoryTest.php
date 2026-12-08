<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Infrastructure\Persistence\RefreshTokenRepository;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use DateTimeImmutable;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Auth\Domain\Repository\RefreshTokenRepositoryContractTestCase;
use Tests\Contracts\CatchesWhatIsThrown;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de las sesiones (refresh tokens), contra una base de verdad (la de tests: ver
 * TestDatabase).
 *
 * Hereda los casos del contrato, que son los mismos que pasa el fake (InMemoryRefreshTokenRepositoryTest),
 * y añade lo que solo hace MySQL: la fila que queda escrita, la clave primaria, la clave foránea con su
 * borrado en cascada, el tamaño de la columna del navegador y la precisión de la caducidad.
 */
#[CoversClass(RefreshTokenRepository::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
final class RefreshTokenRepositoryTest extends RefreshTokenRepositoryContractTestCase
{
    use CatchesWhatIsThrown;

    /** Códigos de MySQL: clave repetida, clave foránea sin fila a la que apuntar y valor que no cabe en la columna. */
    private const NO_REFERENCED_ROW = 1452;
    private const DATA_TOO_LONG = 1406;

    private const NOBODY = '019aff3e-7c3d-7e4f-8a51-6c7d8e9fa0b1';

    private PDO $pdo;

    protected function createRepository(): RefreshTokenRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new RefreshTokenRepository($this->pdo);
    }

    protected function givenUser(string $userId): UserId
    {
        Rows::user($this->pdo, $userId, 'usuario-' . substr($userId, -4) . '@example.com');

        return UserId::fromString($userId);
    }

    #[Test]
    public function it_writes_each_field_to_its_own_column(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon, '2031-12-31 23:59:58', 'Navegador "Ñandú"', '2001:db8::1'));

        self::assertSame(
            [[
                'tokenId' => self::SESSION_A,
                'tokenValue' => str_repeat('a', 64),
                'refreshTokenExpiration' => '2031-12-31 23:59:58',
                'userId' => self::RAMON,
                'userAgent' => 'Navegador "Ñandú"',
                'ip' => '2001:db8::1',
            ]],
            Rows::read($this->pdo, 'SELECT tokenId, tokenValue, refreshTokenExpiration, userId, userAgent, ip FROM refresh_tokens'),
        );
    }

    /**
     * Desde la detección de reutilización, save() inserta o, si la sesión ya está, actualiza solo la marca
     * de uso: así Refresh guarda la sesión vieja marcada. Del resto de la fila no cambia nada, aunque la
     * copia que se guarda traiga otros datos. Diferencia con el fake: el fake sustituye la fila entera.
     */
    #[Test]
    public function saving_a_session_again_only_updates_its_rotation_mark(): void
    {
        $session = self::session(self::SESSION_A, 'a', $this->ramon, userAgent: 'Portátil');
        $this->sessions->save($session);

        $other = self::session(self::SESSION_A, 'b', $this->ramon, userAgent: 'Móvil');
        $other->markAsRotated();
        $this->sessions->save($other);

        self::assertSame(1, Rows::count($this->pdo, 'refresh_tokens'));
        self::assertNull($this->sessions->findByTokenValue(self::value('b')), 'el valor del token no cambia');
        $stored = $this->sessions->findByTokenValue(self::value('a'));
        self::assertSameSession($session, $stored);
        self::assertTrue($stored->wasRotated(), 'la marca de uso sí se guarda');
    }

    /**
     * Lo que el contrato no puede ver: dos peticiones a la vez. La otra petición es un proceso aparte que
     * intenta marcar la misma sesión mientras este test la tiene marcada y sin confirmar. Tiene que esperar
     * el bloqueo de la fila y, cuando este confirma, responder que no la marcó: de dos renovaciones
     * simultáneas con el mismo token solo una cuenta. Una versión que leyera primero y actualizara después
     * vería la sesión sin marcar (lo no confirmado no se ve) y respondería que sí.
     */
    #[Test]
    public function a_second_process_that_marks_the_same_session_at_the_same_time_waits_and_is_told_no(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));
        $id = TokenId::fromString(self::SESSION_A);

        $this->pdo->beginTransaction();
        $child = null;
        try {
            self::assertTrue($this->sessions->markAsRotated($id, new DateTimeImmutable('2030-05-06 07:08:09')));
            $child = self::startChild(self::SESSION_A, '2030-05-06 07:08:10');
            self::waitUntilAnUpdateIsWaiting();
        } finally {
            $this->pdo->commit();
        }
        $result = self::outputOf($child);

        self::assertSame(['marked' => false], $result, 'llegó tarde: la sesión ya estaba marcada');
        self::assertSame('2030-05-06 07:08:09', $this->storedSession('a')->rotatedAt()?->format('Y-m-d H:i:s'));
    }

    /** @return array{0: resource, 1: resource} el proceso y su salida */
    private static function startChild(string $tokenId, string $at): array
    {
        $env = getenv();
        $env['DB_TEST_NAME'] = TestDatabase::nameInUse();
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 3) . '/Support/Database/fixtures/mark-as-rotated.php', $tokenId, $at],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env,
        );
        self::assertIsResource($process, 'no se pudo lanzar el proceso hijo');

        return [$process, $pipes[1]];
    }

    /** Espera (hasta 5 s) a que el hijo esté parado en su UPDATE: así se sabe que le llegó el bloqueo. */
    private static function waitUntilAnUpdateIsWaiting(): void
    {
        $observer = TestDatabase::secondConnection();
        $deadline = microtime(true) + 5;
        do {
            $statement = $observer->query(
                "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE INFO LIKE 'UPDATE refresh_tokens SET rotatedAt%'"
            );
            self::assertInstanceOf(PDOStatement::class, $statement, 'no se pudo consultar la lista de procesos de MySQL');
            $waiting = (int) $statement->fetchColumn();
            if ($waiting > 0) {
                return;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);

        self::fail('El proceso hijo no llegó a esperar el bloqueo en 5 segundos');
    }

    /**
     * @param ?array{0: resource, 1: resource} $child
     * @return array<string, mixed>
     */
    private static function outputOf(?array $child): array
    {
        self::assertNotNull($child);
        [$process, $stdout] = $child;
        $output = (string) stream_get_contents($stdout);
        fclose($stdout);
        proc_close($process);

        $decoded = json_decode($output, true);
        self::assertIsArray($decoded, 'el proceso hijo no respondió JSON: ' . $output);

        return $decoded;
    }

    /** El fake lo acepta: no tiene clave foránea. */
    #[Test]
    public function a_session_cannot_be_saved_for_a_user_that_does_not_exist(): void
    {
        $orphan = self::session(self::SESSION_A, 'a', UserId::fromString(self::NOBODY));

        $rejection = $this->catchFrom(fn() => $this->sessions->save($orphan));

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::NO_REFERENCED_ROW, $rejection->errorInfo[1] ?? null);
        self::assertSame(0, Rows::count($this->pdo, 'refresh_tokens'));
    }

    /** ON DELETE CASCADE: al borrar un usuario se cierran sus sesiones, y solo las suyas. */
    #[Test]
    public function deleting_a_user_takes_its_sessions_with_it(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));
        $this->sessions->save(self::session(self::SESSION_B, 'b', $this->ramon));
        $this->sessions->save(self::session(self::SESSION_C, 'c', $this->begona));

        Rows::write($this->pdo, 'DELETE FROM users WHERE userId = :userId', ['userId' => self::RAMON]);

        self::assertNull($this->sessions->findByTokenValue(self::value('a')));
        self::assertNull($this->sessions->findByTokenValue(self::value('b')));
        self::assertNotNull($this->sessions->findByTokenValue(self::value('c')), 'la de Begoña sigue');
    }

    /** La columna mide letras, no bytes: 500 letras con tilde ocupan 1000 bytes y caben. */
    #[Test]
    public function a_user_agent_of_500_characters_fits(): void
    {
        $longest = str_repeat('ñ', 500);

        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon, userAgent: $longest));

        self::assertSame($longest, $this->storedSession('a')->userAgent());
    }

    /**
     * Así está (fijado tal cual el 2026-12-07; a quién le toca limitarlo está sin decidir). El User-Agent
     * llega de la cabecera de la petición sin ningún límite y la columna admite 500 caracteres. Con uno más
     * MySQL, en modo estricto (el de por defecto), no lo recorta: rechaza la fila. En Login y Refresh eso
     * es un 500 para quien mande una cabecera así de larga, con las credenciales correctas. El fake acepta
     * cualquier largo.
     */
    #[Test]
    public function a_user_agent_longer_than_the_column_is_rejected_not_cut(): void
    {
        $tooLong = str_repeat('a', 501);

        $rejection = $this->catchFrom(fn() => $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon, userAgent: $tooLong)));

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::DATA_TOO_LONG, $rejection->errorInfo[1] ?? null);
        self::assertSame(0, Rows::count($this->pdo, 'refresh_tokens'));
    }

    /**
     * La columna es TIMESTAMP sin decimales y el adaptador manda la fecha sin ellos: los microsegundos se
     * cortan (no se redondean), así que una sesión nunca vive más de lo que dice su entidad. El fake los
     * conserva.
     */
    #[Test]
    public function it_cuts_the_expiration_to_whole_seconds(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon, '2031-12-31 23:59:58.999999'));

        self::assertSame(
            '2031-12-31 23:59:58.000000',
            $this->storedSession('a')->refreshTokenExpiration()->value()->format('Y-m-d H:i:s.u'),
        );
    }

    /**
     * Así está (fijado tal cual el 2026-12-07): igual que en los tokens de verificación, la columna
     * `tokenValue` no distingue mayúsculas ni tildes al comparar. Ver la explicación en
     * VerificationTokenRepositoryTest.
     */
    #[Test]
    public function the_column_also_matches_a_value_written_in_another_case(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));

        $found = $this->sessions->findByTokenValue(TokenValue::fromString(str_repeat('A', 64)));

        self::assertNotNull($found);
        self::assertSame(str_repeat('a', 64), $found->tokenValue()->value(), 'lo que devuelve es el valor guardado, no el recibido');
    }

    #[Test]
    #[DataProvider('idsThatAreNotUuidV7')]
    public function a_stored_id_that_is_not_a_uuid_v7_is_corrupted_data(string $column): void
    {
        $notV7 = '019aff3e-5a1b-4c2d-8e3f-0000000000c1';
        if ($column === 'userId') {
            // La clave foránea exige que ese usuario exista, aunque su id esté mal.
            Rows::user($this->pdo, $notV7, 'id-corrupto@example.com');
        }
        Rows::refreshToken(
            $this->pdo,
            $column === 'tokenId' ? $notV7 : self::SESSION_A,
            $column === 'userId' ? $notV7 : self::RAMON,
            str_repeat('a', 64),
        );

        $this->expectException(CorruptedPersistedDataException::class);

        $this->sessions->findByTokenValue(self::value('a'));
    }

    /** @return array<string, array{string}> */
    public static function idsThatAreNotUuidV7(): array
    {
        return [
            'el id de la sesión' => ['tokenId'],
            'el id del usuario' => ['userId'],
        ];
    }
}
