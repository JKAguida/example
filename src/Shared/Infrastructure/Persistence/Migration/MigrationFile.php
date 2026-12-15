<?php

namespace App\Shared\Infrastructure\Persistence\Migration;

/**
 * Un archivo de migración. El contenido se lee una sola vez, al crearlo: el checksum que se registra es
 * siempre el del SQL que se ejecuta, aunque el archivo cambie mientras tanto.
 */
final class MigrationFile {
    private const NAME_FORMAT = '/\A(\d{3})_.+\.sql\z/';

    private function __construct(
        private readonly string $number,
        private readonly string $name,
        private readonly string $sql
    ){}

    /** @throws MigrationException si el nombre no es NNN_descripcion.sql o el archivo no se puede leer */
    public static function fromPath(string $path):self {
        $name = basename($path);
        if(preg_match(self::NAME_FORMAT, $name, $matches) !== 1){
            throw new MigrationException(
                'El archivo "'.$name.'" no tiene un nombre de migración válido. Renómbralo a NNN_descripcion.sql, con tres cifras (por ejemplo, 016_ejemplo.sql).'
            );
        }

        $sql = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        if($sql === false){
            throw new MigrationException('No se pudo leer la migración "'.$path.'". Revisa que exista y sus permisos.');
        }

        return new self($matches[1], $name, $sql);
    }

    /** Las tres cifras con las que empieza el nombre ("015"): como texto, para no perder los ceros. */
    public function number():string {
        return $this->number;
    }

    public function name():string {
        return $this->name;
    }

    public function sql():string {
        return $this->sql;
    }

    /** SHA-256 del contenido, en hexadecimal (64 caracteres). */
    public function checksum():string {
        return hash('sha256', $this->sql);
    }
}
