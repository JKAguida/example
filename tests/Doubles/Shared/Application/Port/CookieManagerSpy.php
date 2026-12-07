<?php

declare(strict_types=1);

namespace Tests\Doubles\Shared\Application\Port;

use App\Shared\Application\Port\CookieManagerInterface;

/**
 * Espía: no envía cabeceras, solo anota qué cookies se pidieron, con su valor y sus opciones.
 * get() y delete() trabajan sobre lo anotado, como lo haría el navegador.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 *
 * @phpstan-import-type CookieOptions from CookieManagerInterface
 */
class CookieManagerSpy implements CookieManagerInterface
{
    /** @var list<array{key: string, value: string, options: CookieOptions}> */
    private array $sets = [];

    /** @var array<string, string> */
    private array $cookies = [];

    public function set(string $key, string $value, array $options): void
    {
        $this->sets[] = ['key' => $key, 'value' => $value, 'options' => $options];
        $this->cookies[$key] = $value;
    }

    public function delete(string $key): void
    {
        unset($this->cookies[$key]);
    }

    public function get(string $key): ?string
    {
        return $this->cookies[$key] ?? null;
    }

    /** @return list<array{key: string, value: string, options: CookieOptions}> las cookies pedidas, en orden */
    public function sets(): array
    {
        return $this->sets;
    }

    /** Solo para los tests: la cookie que trae el navegador en la petición. No cuenta como pedida por la app. */
    public function browserSends(string $key, string $value): void
    {
        $this->cookies[$key] = $value;
    }
}
