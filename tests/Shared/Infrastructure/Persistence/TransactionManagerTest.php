<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence;

use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Infrastructure\Persistence\TransactionManager;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El TransactionManager contra MySQL de verdad (la base de tests: ver TestDatabase).
 *
 * En los tests de los casos de uso la transacción es un espía que solo anota "begin, commit, rollback".
 * Aquí se comprueba que eso, en MySQL, hace lo que los casos de uso dan por hecho: commit guarda, rollback
 * deshace, y qué pasa cuando se piden fuera de orden.
 *
 * Las escrituras se hacen con SQL directo sobre la tabla `roles` (la que no depende de ninguna otra), para
 * que este test no dependa de ningún repositorio. "Desde fuera" es una segunda conexión: es lo que vería
 * otra petición que llegara a la vez.
 */
#[CoversClass(TransactionManager::class)]
#[UsesClass(EnvironmentLoader::class)]
final class TransactionManagerTest extends TestCase
{
    private const ADMIN_ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a1';
    private const USER_ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a2';
    private const RAMON = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    private PDO $pdo;
    private PDO $outside;
    private TransactionManager $transaction;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::withEmptyTables();
        $this->outside = TestDatabase::secondConnection();
        $this->transaction = new TransactionManager($this->pdo);
    }

    /** Una transacción abierta guarda bloqueos: no se deja ninguna para el test siguiente. */
    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    #[Test]
    public function commit_keeps_what_was_written_inside_the_transaction(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');
        $this->transaction->commit();

        self::assertSame([self::ADMIN_ROLE_ID], $this->roleIdsSeenFrom($this->pdo));
        self::assertSame([self::ADMIN_ROLE_ID], $this->roleIdsSeenFrom($this->outside), 'otra conexión ya lo ve');
    }

    /**
     * Mientras no hay commit, lo escrito solo existe para quien abrió la transacción. Es lo que permite
     * deshacerlo, y por lo que los eventos y las cookies van después del commit.
     */
    #[Test]
    public function nobody_else_sees_what_was_written_until_the_commit(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');

        self::assertSame([self::ADMIN_ROLE_ID], $this->roleIdsSeenFrom($this->pdo), 'la propia transacción sí lo ve');
        self::assertSame([], $this->roleIdsSeenFrom($this->outside), 'desde fuera todavía no existe');
    }

    #[Test]
    public function rollback_undoes_what_was_written_inside_the_transaction(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');
        Rows::role($this->pdo, self::USER_ROLE_ID, 'user_role');
        $this->transaction->rollback();

        self::assertSame([], $this->roleIdsSeenFrom($this->pdo));
        self::assertSame([], $this->roleIdsSeenFrom($this->outside));
    }

    /** Lo que ya estaba confirmado antes de abrir la transacción no lo toca el rollback. */
    #[Test]
    public function rollback_only_undoes_its_own_transaction(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');
        $this->transaction->commit();

        $this->transaction->begin();
        Rows::role($this->pdo, self::USER_ROLE_ID, 'user_role');
        $this->transaction->rollback();

        self::assertSame([self::ADMIN_ROLE_ID], $this->roleIdsSeenFrom($this->outside));
    }

    /**
     * Sin begin(), cada escritura queda confirmada al momento (autocommit) y ya no hay nada que deshacer.
     * Por eso todo caso de uso que escribe más de una cosa abre su transacción.
     */
    #[Test]
    public function without_a_transaction_each_write_is_final_at_once(): void
    {
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');

        self::assertSame([self::ADMIN_ROLE_ID], $this->roleIdsSeenFrom($this->outside));
    }

    /**
     * La transacción es de la conexión. Lo que se escribe por otra conexión queda fuera: el rollback no lo
     * deshace. De ahí que el contenedor entregue la misma instancia de PDO al TransactionManager y a todos
     * los repositorios de una petición.
     */
    #[Test]
    public function what_is_written_through_another_connection_is_outside_the_transaction(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');
        // En otra tabla: dos conexiones escribiendo a la vez en la misma pueden quedarse esperando un bloqueo.
        Rows::user($this->outside, self::RAMON, 'ramon@example.com');
        $this->transaction->rollback();

        self::assertSame([], $this->roleIdsSeenFrom($this->pdo), 'lo de la transacción se deshizo');
        self::assertSame(1, Rows::count($this->pdo, 'users'), 'lo que entró por la otra conexión sigue guardado');
    }

    /**
     * El motivo de que begin() vaya antes del try en los casos de uso (CLAUDE.md, Decisiones → Aplicación):
     * si la transacción no llegó a abrirse, el rollback del catch lanza este error y tapa el original.
     */
    #[Test]
    public function rollback_without_a_transaction_fails(): void
    {
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('There is no active transaction');

        $this->transaction->rollback();
    }

    #[Test]
    public function commit_without_a_transaction_fails(): void
    {
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('There is no active transaction');

        $this->transaction->commit();
    }

    /** Una transacción terminada está terminada: ni se confirma ni se deshace dos veces. */
    #[Test]
    public function a_transaction_cannot_be_rolled_back_after_its_commit(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');
        $this->transaction->commit();

        try {
            $this->transaction->rollback();
            self::fail('Se esperaba PDOException: ya no hay transacción');
        } catch (PDOException $e) {
            self::assertSame('There is no active transaction', $e->getMessage());
        }

        self::assertSame([self::ADMIN_ROLE_ID], $this->roleIdsSeenFrom($this->outside), 'lo confirmado sigue guardado');
    }

    /**
     * No hay transacciones anidadas: un segundo begin() falla y no afecta a la que ya estaba abierta, que
     * sigue pudiendo deshacer todo lo suyo.
     */
    #[Test]
    public function begin_twice_fails_and_the_first_transaction_stays_open(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');

        try {
            $this->transaction->begin();
            self::fail('Se esperaba PDOException: ya hay una transacción abierta');
        } catch (PDOException $e) {
            self::assertSame('There is already an active transaction', $e->getMessage());
        }

        Rows::role($this->pdo, self::USER_ROLE_ID, 'user_role');
        $this->transaction->rollback();

        self::assertSame([], $this->roleIdsSeenFrom($this->pdo), 'el rollback deshizo lo de antes y lo de después del segundo begin()');
    }

    #[Test]
    public function a_new_transaction_can_start_once_the_previous_one_has_ended(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');
        $this->transaction->rollback();

        $this->transaction->begin();
        Rows::role($this->pdo, self::USER_ROLE_ID, 'user_role');
        $this->transaction->commit();

        self::assertSame([self::USER_ROLE_ID], $this->roleIdsSeenFrom($this->outside));
    }

    /**
     * begin() trabaja con la foto que hace su primera lectura. beginReadingLatest() ve lo que otra petición confirme
     * entre medias, y la transacción siguiente vuelve a la foto: la conexión es la misma para toda la app.
     */
    #[Test]
    public function only_a_transaction_that_reads_the_latest_sees_what_others_commit_meanwhile(): void
    {
        $this->transaction->begin();
        self::assertFalse($this->seesWhatIsCommittedMeanwhile(1), 'begin()');
        $this->transaction->commit();

        $this->transaction->beginReadingLatest();
        self::assertTrue($this->seesWhatIsCommittedMeanwhile(2), 'beginReadingLatest()');
        $this->transaction->commit();

        $this->transaction->begin();
        self::assertFalse($this->seesWhatIsCommittedMeanwhile(3), 'begin() después de beginReadingLatest()');
        $this->transaction->commit();
    }

    #[Test]
    public function a_transaction_that_reads_the_latest_can_be_rolled_back(): void
    {
        $this->transaction->beginReadingLatest();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');
        $this->transaction->rollback();

        self::assertSame([], $this->roleIdsSeenFrom($this->outside));
    }

    /** Como begin() dos veces: falla, y la que estaba abierta sigue pudiendo deshacer lo suyo. */
    #[Test]
    public function reading_the_latest_cannot_be_asked_inside_a_transaction(): void
    {
        $this->transaction->begin();
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');

        try {
            $this->transaction->beginReadingLatest();
            self::fail('Se esperaba PDOException: ya hay una transacción abierta');
        } catch (PDOException) {
            $this->transaction->rollback();
        }

        self::assertSame([], $this->roleIdsSeenFrom($this->outside));
    }

    private function seesWhatIsCommittedMeanwhile(int $number): bool
    {
        $before = Rows::count($this->pdo, 'users');
        Rows::user($this->outside, "019aff3e-5a1b-7c2d-8e3f-00000000000$number", "user$number@example.com");

        return Rows::count($this->pdo, 'users') > $before;
    }

    /** @return list<?string> los ids de los roles que ve esa conexión */
    private function roleIdsSeenFrom(PDO $connection): array
    {
        return array_column(Rows::read($connection, 'SELECT roleId FROM roles ORDER BY roleId'), 'roleId');
    }
}
