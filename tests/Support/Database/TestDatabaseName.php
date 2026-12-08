<?php

declare(strict_types=1);

namespace Tests\Support\Database;

/**
 * El nombre de la base de tests, ya comprobado: el seguro que impide que los tests toquen la base real.
 *
 * Los tests de integración borran y vuelven a crear su base en cada ejecución, y usan las mismas
 * credenciales que la app. Lo único que separa esa base de la real es el nombre, así que el nombre se
 * comprueba aquí, sin conexión y antes de que exista ninguna.
 *
 * El constructor es privado: solo se consigue un nombre pasando por resolve(), y TestDatabase no acepta
 * otra cosa para armar su SQL. No hay camino que ejecute algo contra un nombre sin comprobar.
 */
final class TestDatabaseName
{
    private const SUFFIX = '_test';
    private const INFIX = '_test_';

    /** Letras, cifras, guion bajo y guion: lo que cabe entre comillas invertidas sin poder cerrarlas. */
    private const SAFE_IDENTIFIER = '/\A[A-Za-z0-9_-]{1,64}\z/';

    private function __construct(private readonly string $value)
    {
    }

    /**
     * @param string  $realName  la base de la app (DB_NAME): la que no se toca nunca
     * @param ?string $requested lo que diga DB_TEST_NAME; sin valor, se usa <DB_NAME>_test
     */
    public static function resolve(string $realName, ?string $requested = null): self
    {
        if ($realName === '') {
            throw new UnsafeTestDatabaseException(
                'DB_NAME está vacío: sin saber cuál es la base real no se puede garantizar que los tests no la tocan.',
            );
        }

        $name = $requested === null || $requested === '' ? $realName . self::SUFFIX : $requested;

        // Sin distinguir mayúsculas: en Windows y macOS "App" y "app" son la misma base.
        if (strtolower($name) === strtolower($realName)) {
            throw new UnsafeTestDatabaseException(sprintf(
                'La base de tests no puede ser la base real ("%s"). Los tests la borran entera en cada ejecución.',
                $realName,
            ));
        }

        if (!str_ends_with($name, self::SUFFIX) && !str_contains($name, self::INFIX)) {
            throw new UnsafeTestDatabaseException(sprintf(
                'El nombre de la base de tests debe terminar en "%s" o llevar "%s" (se recibió "%s"). '
                . 'Los tests la borran entera en cada ejecución, y sin esa marca podría ser una base con datos.',
                self::SUFFIX,
                self::INFIX,
                $name,
            ));
        }

        if (preg_match(self::SAFE_IDENTIFIER, $name) !== 1) {
            throw new UnsafeTestDatabaseException(sprintf(
                'El nombre de la base de tests solo puede llevar letras, cifras, "_" y "-", hasta 64 caracteres '
                . '(se recibió "%s"): va escrito dentro del SQL.',
                $name,
            ));
        }

        return new self($name);
    }

    public function value(): string
    {
        return $this->value;
    }

    /** El nombre entre comillas invertidas, para CREATE y DROP DATABASE (un nombre no se puede pasar como parámetro). */
    public function quoted(): string
    {
        return '`' . $this->value . '`';
    }
}
