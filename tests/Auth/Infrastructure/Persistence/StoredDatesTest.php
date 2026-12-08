<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\Persistence\RefreshTokenRepository;
use App\Auth\Infrastructure\Persistence\UserRepository;
use App\Auth\Infrastructure\Persistence\VerificationTokenRepository;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * Qué instante queda guardado de verdad cuando un adaptador escribe una fecha.
 *
 * Los tests de cada repositorio comprueban la ida y vuelta: la fecha que se guarda es la que se lee. Eso se
 * cumple siempre que se escriba y se lea con la misma sesión de MySQL. Aquí se mira otra cosa: si lo que
 * MySQL guardó es el momento que la app quería decir.
 */
#[CoversClass(UserRepository::class)]
#[CoversClass(VerificationTokenRepository::class)]
#[CoversClass(RefreshTokenRepository::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
final class StoredDatesTest extends TestCase
{
    private const RAMON = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const TOKEN = '019aff3e-5a1b-7c2d-8e3f-0000000000b1';
    private const SESSION = '019aff3e-5a1b-7c2d-8e3f-0000000000c1';

    /** Mediodía en UTC, lejos de cualquier cambio de día. */
    private const NOON = '2030-06-15 12:00:00';

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::withEmptyTables();
    }

    /**
     * La app trabaja en UTC y la sesión de MySQL también (MySqlConnection, desde el 2026-12-07).
     *
     * Los adaptadores mandan las fechas como texto sin zona ('2030-06-15 12:00:00') y las columnas son
     * TIMESTAMP, que MySQL guarda como un instante: para convertir el texto usa la zona horaria de la
     * sesión. Antes la conexión no fijaba ninguna y valía la del servidor (aquí CST): "mediodía" se guardaba
     * como mediodía de allí, seis horas después. No se notaba mientras se escribiera y se leyera con la misma
     * zona, pero en una misma fila convivían dos criterios (los createdAt que pone MySQL sí eran el instante
     * real, ver el otro test) y todo se movía al cambiar de servidor. Las filas de antes las corrige la
     * migración 007 (ver StoredDatesMigrationTest).
     */
    #[Test]
    public function the_dates_the_app_writes_are_stored_as_the_instant_they_mean(): void
    {
        $noon = new DateTimeImmutable(self::NOON, new DateTimeZone('UTC'));
        $this->saveAUserATokenAndASessionDatedAt($noon);

        $stored = Rows::read($this->pdo, <<<'SQL'
            SELECT
                (SELECT UNIX_TIMESTAMP(createdAt) FROM users) AS `users.createdAt`,
                (SELECT UNIX_TIMESTAMP(updatedAt) FROM users) AS `users.updatedAt`,
                (SELECT UNIX_TIMESTAMP(tokenExpiration) FROM verification_tokens) AS `verification_tokens.tokenExpiration`,
                (SELECT UNIX_TIMESTAMP(refreshTokenExpiration) FROM refresh_tokens) AS `refresh_tokens.refreshTokenExpiration`,
                @@session.time_zone AS sessionTimeZone
            SQL)[0];

        self::assertSame('+00:00', $stored['sessionTimeZone']);
        unset($stored['sessionTimeZone']);
        $instants = array_map(intval(...), $stored);
        $meant = $noon->getTimestamp();

        self::assertSame(array_fill_keys(array_keys($instants), $meant), $instants);
    }

    /**
     * El contraste con el test anterior: las fechas que rellena MySQL (DEFAULT CURRENT_TIMESTAMP) son el
     * instante real, sea cual sea la zona de la sesión. El margen de un minuto sobra para distinguirlo de un
     * desfase de zona horaria, que es de horas.
     */
    #[Test]
    public function the_dates_mysql_fills_in_by_itself_are_the_real_instant(): void
    {
        $this->saveAUserATokenAndASessionDatedAt(new DateTimeImmutable(self::NOON, new DateTimeZone('UTC')));

        $createdAt = Rows::read($this->pdo, <<<'SQL'
            SELECT
                (SELECT UNIX_TIMESTAMP(createdAt) FROM verification_tokens) AS `verification_tokens.createdAt`,
                (SELECT UNIX_TIMESTAMP(createdAt) FROM refresh_tokens) AS `refresh_tokens.createdAt`
            SQL)[0];

        foreach ($createdAt as $column => $instant) {
            self::assertEqualsWithDelta(time(), (int) $instant, 60, $column);
        }
    }

    /** Las tres entidades con fecha, todas con el mismo instante, guardadas con los adaptadores reales. */
    private function saveAUserATokenAndASessionDatedAt(DateTimeImmutable $moment): void
    {
        $userId = UserId::fromString(self::RAMON);

        (new UserRepository($this->pdo))->save(User::reconstitute(
            $userId,
            UserName::create('Ramón'),
            LastName::create('Núñez'),
            Email::create('ramon@example.com'),
            Password::create('hash-de-relleno'),
            false,
            $moment,
            $moment,
        ));

        // Con la zona escrita, para que la fecha sea ese instante tenga la zona que tenga PHP por defecto.
        (new VerificationTokenRepository($this->pdo))->save(VerificationToken::reconstitute(
            TokenId::fromString(self::TOKEN),
            TokenValue::fromString(str_repeat('a', 64)),
            TokenExpiration::fromString($moment->format(DATE_ATOM)),
            TokenType::EmailConfirmation,
            $userId,
        ));

        (new RefreshTokenRepository($this->pdo))->save(RefreshToken::reconstitute(
            TokenId::fromString(self::SESSION),
            TokenValue::fromString(str_repeat('b', 64)),
            RefreshTokenExpiration::fromString($moment->format(DATE_ATOM)),
            $userId,
            'Navegador de prueba',
            '203.0.113.7',
        ));
    }
}
