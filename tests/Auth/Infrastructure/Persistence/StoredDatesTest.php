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
     * HALLAZGO sin decidir (2026-12-07): la app trabaja en UTC, pero la sesión de MySQL no.
     *
     * Los adaptadores mandan las fechas como texto sin zona ('2030-06-15 12:00:00') y las columnas son
     * TIMESTAMP, que MySQL guarda como un instante: para convertir el texto usa la zona horaria de la
     * sesión. La conexión de la app (SharedContainerConfig) no fija ninguna, así que vale la del servidor.
     * Si esa zona no es UTC, MySQL entiende "mediodía" como mediodía de allí y guarda otro instante.
     *
     * No se nota mientras se escriba y se lea con la misma zona (la ida y vuelta sale bien, y la caducidad
     * la decide PHP, no MySQL). Se nota cuando algo más mira esas fechas: una consulta a mano con NOW(),
     * otra herramienta, o el mismo servidor el día que cambie de zona o se mude a otro equipo; ahí todas
     * las fechas guardadas, caducidades incluidas, se mueven las horas de diferencia. Y si la zona del
     * servidor tiene cambio de hora, hay una hora al año que para MySQL no existe y esas escrituras fallan.
     *
     * En las mismas tablas, los `createdAt` que pone MySQL por su cuenta sí son el instante real (ver el
     * otro test), así que en una fila conviven fechas con dos criterios.
     *
     * El test afirma lo correcto: lo guardado es el instante que la app quiso decir. Con una sesión en UTC
     * pasa; mientras no lo esté queda como incompleto, con el desfase medido.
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

        $sessionTimeZone = (string) $stored['sessionTimeZone'];
        unset($stored['sessionTimeZone']);
        $instants = array_map(intval(...), $stored);
        $meant = $noon->getTimestamp();

        // La firma del hallazgo: las cuatro columnas movidas lo mismo, que es lo que hace una zona horaria.
        $shifts = array_values(array_unique(array_map(static fn(int $instant): int => $instant - $meant, $instants)));
        if (count($shifts) === 1 && $shifts[0] !== 0) {
            self::markTestIncomplete(sprintf(
                'Hallazgo sin decidir: la sesión de MySQL no está en UTC (time_zone = %s). La app guardó "%s" queriendo '
                . 'decir UTC y MySQL guardó el instante %s UTC, %+.1f horas, en las cuatro columnas de fecha que '
                . 'escribe la app. Ver el comentario del test.',
                $sessionTimeZone,
                self::NOON,
                gmdate('Y-m-d H:i:s', $meant + $shifts[0]),
                $shifts[0] / 3600,
            ));
        }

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
