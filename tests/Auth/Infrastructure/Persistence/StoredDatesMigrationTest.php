<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * La migración 007 corrige las fechas guardadas antes de que la sesión de MySQL fuera UTC (2026-12-07).
 *
 * Hasta entonces la app escribía "12:00" queriendo decir UTC y MySQL, con la sesión en la zona del servidor
 * (SYSTEM), guardaba el instante "12:00 hora local". La migración vuelve a poner en cada columna que escribe
 * la app el instante que quiso decir, y deja como están las que rellena MySQL (createdAt de los tokens,
 * updatedAt de las tablas de tokens), que ya eran el instante real.
 *
 * Aquí se escriben filas como lo hacía la app (una segunda conexión con la sesión en SYSTEM), se aplica el
 * archivo de la migración y se mira el instante guardado con UNIX_TIMESTAMP(), que no depende de la zona. En
 * un servidor que ya está en UTC la migración no cambia nada, y el test pasa igual.
 *
 * No es un test de una clase de src/: prueba un archivo SQL (por eso #[CoversNothing]).
 */
#[CoversNothing]
final class StoredDatesMigrationTest extends TestCase
{
    private const MIGRATION = __DIR__ . '/../../../../database/migrations/007_store_app_dates_as_utc_instants.sql';

    private const RAMON = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const TOKEN = '019aff3e-5a1b-7c2d-8e3f-0000000000b1';
    private const USED_SESSION = '019aff3e-5a1b-7c2d-8e3f-0000000000c1';
    private const LIVE_SESSION = '019aff3e-5a1b-7c2d-8e3f-0000000000c2';

    /** Lo que la app quiso decir, en UTC. Dos fechas distintas para que no se crucen columnas. */
    private const CREATED = '2026-11-20 09:15:00';
    private const LATER = '2026-12-01 12:00:00';

    /** La conexión compartida de los tests, que ya va en UTC: solo para leer. */
    private PDO $pdo;

    #[Test]
    public function the_dates_the_app_wrote_become_the_instants_it_meant(): void
    {
        $this->writeLikeTheAppDidBefore();

        $this->applyTheMigration();

        self::assertSame(
            [
                'users.createdAt' => self::instant(self::CREATED),
                'users.updatedAt' => self::instant(self::LATER),
                'verification_tokens.tokenExpiration' => self::instant(self::LATER),
                'refresh_tokens.refreshTokenExpiration' => self::instant(self::LATER),
                'refresh_tokens.rotatedAt' => self::instant(self::CREATED),
            ],
            $this->storedInstants(),
        );
    }

    /** Una sesión sin usar sigue sin usar: CONVERT_TZ(NULL) es NULL. */
    #[Test]
    public function a_session_that_was_never_used_stays_unused(): void
    {
        $this->writeLikeTheAppDidBefore();

        $this->applyTheMigration();

        $rotatedAt = Rows::read($this->pdo, 'SELECT rotatedAt FROM refresh_tokens WHERE tokenId = :id', ['id' => self::LIVE_SESSION]);
        self::assertSame([['rotatedAt' => null]], $rotatedAt);
    }

    /**
     * Lo que rellena MySQL ya era el instante real: la migración no lo toca. Tampoco deja que MySQL ponga
     * la hora de ahora en los updatedAt con ON UPDATE CURRENT_TIMESTAMP al cambiar la fila.
     */
    #[Test]
    public function the_dates_mysql_filled_in_by_itself_are_left_as_they_were(): void
    {
        $this->writeLikeTheAppDidBefore();
        $before = $this->instantsMysqlFilledIn();

        $this->applyTheMigration();

        self::assertSame($before, $this->instantsMysqlFilledIn());
    }

    /**
     * Una conexión aparte con la sesión en la zona del servidor, como la de la app hasta el 2026-12-07. Los
     * createdAt y updatedAt de los tokens los pone MySQL, con una fecha pasada fija para poder compararlos.
     */
    private function writeLikeTheAppDidBefore(): void
    {
        $this->pdo = TestDatabase::withEmptyTables();
        $old = TestDatabase::secondConnection();
        $old->exec("SET time_zone = 'SYSTEM'");

        Rows::write($old, 'INSERT INTO users (userId, userName, lastName, email, pass, isVerified, createdAt, updatedAt)
            VALUES (:id, "Ramón", "Núñez", "ramon@example.com", "hash", 1, :created, :updated)',
            ['id' => self::RAMON, 'created' => self::CREATED, 'updated' => self::LATER]);
        Rows::write($old, 'INSERT INTO verification_tokens (tokenId, tokenValue, tokenExpiration, tokenType, userId, createdAt, updatedAt)
            VALUES (:id, :value, :expiration, "email_confirmation", :user, "2026-11-01 00:00:00", "2026-11-02 00:00:00")',
            ['id' => self::TOKEN, 'value' => str_repeat('a', 64), 'expiration' => self::LATER, 'user' => self::RAMON]);
        foreach ([self::USED_SESSION => self::CREATED, self::LIVE_SESSION => null] as $session => $rotatedAt) {
            Rows::write($old, 'INSERT INTO refresh_tokens (tokenId, tokenValue, refreshTokenExpiration, userId, userAgent, ip, rotatedAt, createdAt, updatedAt)
                VALUES (:id, :value, :expiration, :user, "Navegador", "203.0.113.7", :rotated, "2026-11-01 00:00:00", "2026-11-02 00:00:00")',
                ['id' => $session, 'value' => str_repeat(substr($session, -1), 64), 'expiration' => self::LATER, 'user' => self::RAMON, 'rotated' => $rotatedAt]);
        }
    }

    /**
     * Como se aplica a mano: el archivo entero, en una conexión nueva cuya sesión empieza en la zona del
     * servidor, como la del cliente de MySQL. La migración tiene que poner ella misma la sesión en UTC.
     */
    private function applyTheMigration(): void
    {
        $sql = file_get_contents(self::MIGRATION);
        self::assertIsString($sql, 'No se encontró la migración 007');

        $byHand = TestDatabase::secondConnection();
        $byHand->exec("SET time_zone = 'SYSTEM'");
        $byHand->exec($sql);
    }

    /** @return array<string, int> */
    private function storedInstants(): array
    {
        $row = Rows::read($this->pdo, 'SELECT
            (SELECT UNIX_TIMESTAMP(createdAt) FROM users) AS `users.createdAt`,
            (SELECT UNIX_TIMESTAMP(updatedAt) FROM users) AS `users.updatedAt`,
            (SELECT UNIX_TIMESTAMP(tokenExpiration) FROM verification_tokens) AS `verification_tokens.tokenExpiration`,
            (SELECT UNIX_TIMESTAMP(refreshTokenExpiration) FROM refresh_tokens WHERE tokenId = :used) AS `refresh_tokens.refreshTokenExpiration`,
            (SELECT UNIX_TIMESTAMP(rotatedAt) FROM refresh_tokens WHERE tokenId = :used) AS `refresh_tokens.rotatedAt`',
            ['used' => self::USED_SESSION])[0];

        return array_map(intval(...), $row);
    }

    /** @return array<string, int> */
    private function instantsMysqlFilledIn(): array
    {
        $row = Rows::read($this->pdo, 'SELECT
            (SELECT UNIX_TIMESTAMP(createdAt) FROM verification_tokens) AS `verification_tokens.createdAt`,
            (SELECT UNIX_TIMESTAMP(updatedAt) FROM verification_tokens) AS `verification_tokens.updatedAt`,
            (SELECT UNIX_TIMESTAMP(createdAt) FROM refresh_tokens WHERE tokenId = :used) AS `refresh_tokens.createdAt`,
            (SELECT UNIX_TIMESTAMP(updatedAt) FROM refresh_tokens WHERE tokenId = :used) AS `refresh_tokens.updatedAt`',
            ['used' => self::USED_SESSION])[0];

        return array_map(intval(...), $row);
    }

    private static function instant(string $utc): int
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->getTimestamp();
    }
}
