<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\TestDatabaseName;
use Tests\Support\Database\UnsafeTestDatabaseException;

/**
 * El seguro de la base de tests: los tests de integración borran su base entera en cada ejecución, y lo
 * único que la separa de la base real es el nombre. TestDatabaseName decide, sin conexión, si un nombre se
 * puede usar; si no, lanza y no se llega a ejecutar ningún SQL.
 *
 * Vive aquí, junto a los tests que usan la base, porque es apoyo de tests y no tiene una clase de `src/`
 * a la que corresponder. Por lo mismo no cubre código de producción (#[CoversNothing]).
 */
#[CoversNothing]
final class TestDatabaseNameTest extends TestCase
{
    /** Sin DB_TEST_NAME, la base de tests es la real con "_test" detrás. */
    #[Test]
    #[DataProvider('noRequestedName')]
    public function without_a_requested_name_it_is_the_real_name_plus_test(?string $requested): void
    {
        self::assertSame('app_test', TestDatabaseName::resolve('app', $requested)->value());
    }

    /** @return array<string, array{?string}> */
    public static function noRequestedName(): array
    {
        return [
            'DB_TEST_NAME sin definir' => [null],
            'DB_TEST_NAME vacía' => [''],
        ];
    }

    #[Test]
    #[DataProvider('acceptableNames')]
    public function it_accepts_a_requested_name_that_is_clearly_a_test_database(string $requested): void
    {
        self::assertSame($requested, TestDatabaseName::resolve('app', $requested)->value());
    }

    /** @return array<string, array{string}> */
    public static function acceptableNames(): array
    {
        return [
            'termina en _test' => ['otra_test'],
            'lleva _test_ (una segunda base para ejecutar a la vez)' => ['app_test_2'],
            'con guion' => ['mi-app_test'],
            'la derivada, pedida a mano' => ['app_test'],
        ];
    }

    /** El caso que no puede pasar nunca: apuntar los tests a la base de la app. */
    #[Test]
    #[DataProvider('theRealDatabase')]
    public function it_refuses_the_real_database(string $realName, string $requested): void
    {
        $this->expectException(UnsafeTestDatabaseException::class);
        $this->expectExceptionMessage('no puede ser la base real');

        TestDatabaseName::resolve($realName, $requested);
    }

    /** @return array<string, array{string, string}> */
    public static function theRealDatabase(): array
    {
        return [
            'el mismo nombre' => ['app', 'app'],
            // En Windows y macOS MySQL no distingue mayúsculas en los nombres de las bases.
            'el mismo nombre con otras mayúsculas' => ['app', 'APP'],
            'la base real ya se llama algo_test' => ['app_test', 'app_test'],
            'la base real lleva _test_ y con otras mayúsculas' => ['App_test_1', 'app_test_1'],
        ];
    }

    /** Un nombre sin la marca podría ser cualquier base con datos: tampoco se toca. */
    #[Test]
    #[DataProvider('namesWithoutTheMark')]
    public function it_refuses_a_name_that_does_not_say_it_is_a_test_database(string $requested): void
    {
        $this->expectException(UnsafeTestDatabaseException::class);
        $this->expectExceptionMessage('debe terminar en "_test"');

        TestDatabaseName::resolve('app', $requested);
    }

    /** @return array<string, array{string}> */
    public static function namesWithoutTheMark(): array
    {
        return [
            'otra base cualquiera' => ['produccion'],
            'test sin el guion bajo' => ['apptest'],
            'test al principio' => ['test_app'],
            'la marca en mayúsculas' => ['app_TEST'],
            '_test seguido de algo sin otro guion bajo' => ['app_tests'],
            'solo espacios' => ['   '],
        ];
    }

    /**
     * El nombre va escrito dentro del SQL (CREATE y DROP DATABASE no admiten parámetros), así que no puede
     * llevar nada con lo que salirse de las comillas.
     */
    #[Test]
    #[DataProvider('namesThatCouldBreakTheSql')]
    public function it_refuses_a_name_that_could_break_out_of_the_sql(string $requested): void
    {
        $this->expectException(UnsafeTestDatabaseException::class);
        $this->expectExceptionMessage('solo puede llevar letras, cifras');

        TestDatabaseName::resolve('app', $requested);
    }

    /** @return array<string, array{string}> */
    public static function namesThatCouldBreakTheSql(): array
    {
        return [
            'una comilla invertida y otra sentencia' => ['x`; DROP DATABASE app; -- _test'],
            'un espacio' => ['mi base_test'],
            'un punto' => ['app.users_test'],
            'un salto de línea al final' => ["app_test_2\n"],
            'más de 64 caracteres' => [str_repeat('a', 60) . '_test'],
        ];
    }

    /** Sin saber cuál es la base real no hay forma de garantizar que no es la que se va a borrar. */
    #[Test]
    public function it_refuses_to_work_without_knowing_the_real_database(): void
    {
        $this->expectException(UnsafeTestDatabaseException::class);
        $this->expectExceptionMessage('DB_NAME está vacío');

        TestDatabaseName::resolve('', 'app_test');
    }

    /** Si la base real tiene un nombre que no cabe entre comillas, tampoco se deriva nada de él. */
    #[Test]
    public function it_refuses_a_derived_name_that_would_not_be_safe_either(): void
    {
        $this->expectException(UnsafeTestDatabaseException::class);

        TestDatabaseName::resolve('mi`base', null);
    }

    #[Test]
    public function the_name_goes_between_backticks_into_the_sql(): void
    {
        self::assertSame('`app_test`', TestDatabaseName::resolve('app')->quoted());
    }
}
