<?php

namespace App\Shared\Infrastructure\Persistence\Migration;

/** La carpeta de las migraciones: la revisa entera antes de devolver nada. */
final class MigrationDirectory {
    public function __construct(private readonly string $path){}

    /**
     * Los archivos .sql, en orden numérico.
     *
     * @return non-empty-list<MigrationFile>
     * @throws MigrationException si no hay ninguno, alguno tiene mal el nombre o dos comparten número
     */
    public function files():array {
        $names = is_dir($this->path) ? scandir($this->path) : false;
        if($names === false){
            throw new MigrationException('No se pudo leer la carpeta de migraciones "'.$this->path.'". Revisa que exista y sus permisos.');
        }

        $files = [];
        foreach($names as $name){
            if(!str_ends_with($name, '.sql')) continue;

            $files[] = MigrationFile::fromPath($this->path.'/'.$name);
        }
        if($files === []){
            throw new MigrationException('No hay ninguna migración (.sql) en la carpeta "'.$this->path.'".');
        }

        // Todos los números tienen tres cifras: el orden como texto es el numérico.
        usort($files, static fn(MigrationFile $a, MigrationFile $b):int => strcmp($a->number(), $b->number()));
        self::ensureNumbersAreUnique($files);

        return $files;
    }

    /** @param list<MigrationFile> $files ya ordenados: dos con el mismo número quedan seguidos */
    private static function ensureNumbersAreUnique(array $files):void {
        $previous = null;
        foreach($files as $file){
            if($previous !== null && $previous->number() === $file->number()){
                throw new MigrationException(
                    'Dos migraciones tienen el número '.$file->number().': "'.$previous->name().'" y "'.$file->name().'". Cambia el de una.'
                );
            }
            $previous = $file;
        }
    }
}
