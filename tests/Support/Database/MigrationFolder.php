<?php

declare(strict_types=1);

namespace Tests\Support\Database;

use RuntimeException;

/** Una carpeta temporal con migraciones de mentira, para no tocar database/migrations. Cada test borra la suya. */
final class MigrationFolder
{
    private function __construct(private readonly string $path)
    {
    }

    public static function create(): self
    {
        $path = sys_get_temp_dir() . '/migrations_' . bin2hex(random_bytes(8));
        if (!mkdir($path, 0700)) {
            throw new RuntimeException('No se pudo crear la carpeta temporal ' . $path);
        }

        return new self($path);
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Escribe el archivo (o lo reemplaza) y devuelve su ruta. */
    public function add(string $name, string $content = 'SELECT 1;'): string
    {
        $file = $this->path . '/' . $name;
        if (file_put_contents($file, $content) === false) {
            throw new RuntimeException('No se pudo escribir ' . $file);
        }

        return $file;
    }

    /** Borra la carpeta y sus archivos. No entra en subcarpetas: add() no las crea. */
    public function delete(): void
    {
        foreach (array_diff(scandir($this->path) ?: [], ['.', '..']) as $name) {
            unlink($this->path . '/' . $name);
        }
        rmdir($this->path);
    }
}
