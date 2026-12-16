<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence;

use App\Shared\Application\Port\AttemptLimiterInterface;
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use App\Shared\Infrastructure\Persistence\AttemptLimiter;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Shared\Application\Port\AttemptLimiterContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/** El limitador contra MySQL: el contrato, qué queda escrito y varias peticiones a la vez. */
#[CoversClass(AttemptLimiter::class)]
#[UsesClass(AttemptLimit::class)]
#[UsesClass(TooManyAttemptsException::class)]
#[UsesClass(MySqlConnection::class)]
final class AttemptLimiterTest extends AttemptLimiterContractTestCase
{
    private PDO $pdo;

    protected function createLimiter(): AttemptLimiterInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new AttemptLimiter($this->pdo);
    }

    protected function letEveryWindowPass(): void
    {
        Rows::write($this->pdo, "UPDATE attempt_counters SET expiresAt = '2026-01-01 00:00:00'");
    }

    /** El sujeto puede ser un email o una ip: en la tabla solo queda su hash. */
    #[Test]
    public function it_stores_the_hash_and_not_the_subject(): void
    {
        $limit = new AttemptLimit('login', 'ana@example.com', 5, 900);

        $before = time();
        $this->limiter->hit($limit);
        $this->limiter->hit($limit);
        $after = time();

        $rows = Rows::read($this->pdo, 'SELECT counterKey, attempts, CAST(UNIX_TIMESTAMP(expiresAt) AS CHAR) AS expiresAt FROM attempt_counters');
        self::assertCount(1, $rows);
        self::assertSame($limit->key(), $rows[0]['counterKey']);
        self::assertSame('2', $rows[0]['attempts']);
        self::assertGreaterThanOrEqual($before + 900, (int) $rows[0]['expiresAt']);
        self::assertLessThanOrEqual($after + 900, (int) $rows[0]['expiresAt']);
    }

    /** Ventana fija: insistir con el límite superado no aleja el momento de volver a intentarlo. */
    #[Test]
    public function a_rejected_attempt_does_not_extend_the_window(): void
    {
        $limit = new AttemptLimit('login', 'ana', 1, 900);
        $this->limiter->hit($limit);
        Rows::write($this->pdo, 'UPDATE attempt_counters SET expiresAt = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 100 SECOND)');

        $error = $this->catchFrom(fn () => $this->limiter->hit($limit));

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertLessThanOrEqual(100, $error->retryAfterSeconds());
        self::assertGreaterThan(90, $error->retryAfterSeconds());
    }

    /**
     * Doce peticiones a la vez con máximo 5: pasan exactamente 5. Son procesos aparte que esperan a la misma hora
     * para empezar. Leer el contador y después sumarle uno dejaría pasar de más: varias leerían el mismo número.
     */
    #[Test]
    public function of_twelve_simultaneous_attempts_exactly_the_maximum_gets_through(): void
    {
        $results = self::resultsOfTwelveProcesses('una-vez');

        sort($results);
        self::assertSame([...array_fill(0, 5, 'pasa'), ...array_fill(0, 7, 'rechazado')], $results);
        self::assertSame(1, Rows::count($this->pdo, 'attempt_counters'));
    }

    /**
     * Contar y poner a cero el mismo contador a la vez (varios logins correctos con la misma cuenta). Con un DELETE en
     * clear(), MySQL aborta alguna de las peticiones por deadlock (error 1213) y el login respondería 500.
     */
    #[Test]
    public function counting_and_clearing_at_the_same_time_does_not_deadlock(): void
    {
        self::assertSame(array_fill(0, 12, 'sin errores'), self::resultsOfTwelveProcesses('contar-y-borrar'));
    }

    /** @return list<string> lo que escribió cada proceso */
    private static function resultsOfTwelveProcesses(string $mode): array
    {
        $startAt = sprintf('%.6F', microtime(true) + 1.0);
        $children = [];
        for ($i = 0; $i < 12; $i++) {
            $children[] = self::startChild($startAt, $mode);
        }

        $results = [];
        foreach ($children as [$process, $stdout]) {
            $results[] = (string) stream_get_contents($stdout);
            fclose($stdout);
            proc_close($process);
        }

        return $results;
    }

    /** @return array{0: resource, 1: resource} el proceso y su salida */
    private static function startChild(string $startAt, string $mode): array
    {
        $env = getenv();
        $env['DB_TEST_NAME'] = TestDatabase::nameInUse();
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 3) . '/Support/Database/fixtures/hit-attempt-limit.php', $startAt, $mode],
            [1 => ['pipe', 'w']],
            $pipes,
            null,
            $env,
        );
        self::assertIsResource($process, 'no se pudo lanzar el proceso hijo');

        return [$process, $pipes[1]];
    }
}
