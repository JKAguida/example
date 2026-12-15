<?php

namespace App\Shared\Infrastructure\Persistence\Migration;

use PDO;

/** Junta los archivos de migración con lo registrado en la base. */
final class Migrator {
    public function __construct(
        private readonly PDO $pdo,
        private readonly MigrationDirectory $directory,
        private readonly MigrationRegistry $registry
    ){}

    /**
     * Cada migración con su estado, en orden numérico: las que tienen archivo y las registradas que ya no lo
     * tienen. No escribe en la base. En una base sin registro salen todas como pendientes, y no se sabe si lo
     * están: preguntar antes a lacksRegistry().
     *
     * @return list<MigrationStatus>
     * @throws MigrationException si la carpeta de migraciones tiene algún error
     */
    public function status():array {
        $records = array_column($this->registry->records(), null, 'number');

        $statuses = [];
        foreach($this->directory->files() as $file){
            $record = $records[$file->number()] ?? null;
            unset($records[$file->number()]);

            $statuses[] = $record === null
                ? new MigrationStatus($file->number(), $file->name(), MigrationState::Pending)
                : new MigrationStatus(
                    $file->number(),
                    $file->name(),
                    $record['state'],
                    modified: $record['checksum'] !== $file->checksum()
                );
        }

        // Las que quedan están registradas y no tienen archivo.
        foreach($records as $record){
            $statuses[] = new MigrationStatus($record['number'], $record['fileName'], $record['state'], fileMissing: true);
        }

        usort($statuses, static fn(MigrationStatus $a, MigrationStatus $b):int => strcmp($a->number(), $b->number()));
        return $statuses;
    }

    /**
     * La base ya tiene tablas, pero nada dice qué migraciones las crearon. Una base vacía no es este caso:
     * ahí se sabe que están todas pendientes.
     */
    public function lacksRegistry():bool {
        return $this->registry->records() === [] && $this->databaseHasTables();
    }

    /**
     * Registra como aplicadas, sin ejecutarlas, todas las migraciones hasta ese número incluido. Es para la
     * primera vez en una base que ya existía. El número lo dice quien la conoce: aquí no se puede comprobar.
     *
     * @return int cuántas registró
     * @throws MigrationException si la base no está sin registro o ningún archivo tiene ese número
     */
    public function baseline(string $number):int {
        if($this->registry->records() !== []){
            throw new MigrationException('Esta base ya tiene migraciones registradas: --baseline solo sirve la primera vez. No se cambió nada.');
        }
        if(!$this->databaseHasTables()){
            throw new MigrationException('Esta base está vacía y no necesita --baseline: todas las migraciones están pendientes. No se cambió nada.');
        }

        $files = $this->directory->files();
        if(!in_array($number, array_map(static fn(MigrationFile $file):string => $file->number(), $files), true)){
            throw new MigrationException('Ninguna migración tiene el número "'.$number.'". Escribe las tres cifras con las que empieza el archivo (por ejemplo, 015). No se cambió nada.');
        }
        $applied = array_filter($files, static fn(MigrationFile $file):bool => strcmp($file->number(), $number) <= 0);

        $this->registry->createTable();
        // Todas o ninguna: con solo algunas registradas, repetir el baseline se negaría.
        $this->pdo->beginTransaction();
        try {
            foreach($applied as $file){
                $this->registry->add($file, MigrationState::Applied);
            }
            $this->pdo->commit();
        } catch (\Throwable $th) {
            $this->pdo->rollBack();
            throw $th;
        }
        return count($applied);
    }

    /**
     * Sin contar schema_migrations: si en una base vacía falla la primera migración y se devuelve a pendiente,
     * queda esa tabla sin filas y la base sigue estando vacía.
     */
    private function databaseHasTables():bool {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> :registry"
        );
        $statement->execute(['registry' => MigrationRegistry::TABLE]);
        return (int)$statement->fetchColumn() > 0;
    }
}
