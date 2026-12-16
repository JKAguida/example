<?php

namespace App\Shared\Infrastructure\Persistence\Migration;

use PDO;
use PDOException;

/** Junta los archivos de migración con lo registrado en la base. */
final class Migrator {
    /** El código de MySQL para una clave repetida (ER_DUP_ENTRY). */
    private const DUPLICATE_KEY = 1062;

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

        $last = $this->fileWithNumber($number);
        $applied = array_filter(
            $this->directory->files(),
            static fn(MigrationFile $file):bool => strcmp($file->number(), $last->number()) <= 0
        );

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
     * Ejecuta una migración pendiente y la registra. Su fila se guarda antes, como incompleta: MySQL no deshace un
     * CREATE ni un ALTER, así que si el SQL falla (o el proceso muere) tiene que constar que se empezó.
     *
     * @throws MigrationException si no se puede aplicar ahora o si el SQL falla; en este caso queda incompleta
     */
    public function apply(string $number):void {
        $this->ensureNoneIsIncomplete();
        if($this->lacksRegistry()){
            throw new MigrationException('Esta base tiene tablas, pero no consta qué migraciones se le aplicaron: no se aplica ninguna sin un --baseline.');
        }
        $file = $this->fileWithNumber($number);

        $this->registry->createTable();
        $this->registerAsStarted($file);
        try {
            $this->run($file->sql());
        } catch (\Throwable $th) {
            throw new MigrationException(
                'La migración "'.$file->name().'" falló y quedó incompleta: '.$th->getMessage()."\n".self::howToResolve($file->number()),
                0,
                $th
            );
        }
        $this->registry->markApplied($file);
    }

    /**
     * Con una a medias no se sabe en qué estado está la base: no se aplica nada más hasta resolverla.
     *
     * @throws MigrationException si hay alguna incompleta; el mensaje dice cómo resolverla
     */
    public function ensureNoneIsIncomplete():void {
        foreach($this->registry->records() as $record){
            if($record['state'] !== MigrationState::Incomplete) continue;

            throw new MigrationException(
                'La migración "'.$record['fileName'].'" está incompleta: se empezó y no consta que terminara. No se aplica ninguna más hasta resolverla.'
                ."\n".self::howToResolve($record['number'])
            );
        }
    }

    /**
     * Da por aplicada una incompleta: alguien la terminó a mano. No ejecuta su SQL.
     *
     * @throws MigrationException si no está incompleta o ya no tiene archivo (sin él no hay checksum que guardar)
     */
    public function markApplied(string $number):void {
        $this->ensureItIsIncomplete($number);
        $this->registry->markApplied($this->fileWithNumber($number));
    }

    /**
     * Devuelve a pendiente una incompleta: alguien deshizo a mano lo que llegó a hacer. No ejecuta su SQL.
     *
     * @throws MigrationException si no está incompleta
     */
    public function markPending(string $number):void {
        $this->ensureItIsIncomplete($number);
        $this->registry->remove($number);
    }

    private function ensureItIsIncomplete(string $number):void {
        foreach($this->registry->records() as $record){
            if($record['number'] === $number && $record['state'] === MigrationState::Incomplete) return;
        }
        throw new MigrationException('La migración "'.$number.'" no está incompleta: no hay nada que resolver. Mira su estado con: php bin/cli.php migrate-status. No se cambió nada.');
    }

    /** Si otro proceso la registró antes, la clave primaria rechaza la fila y el SQL no llega a ejecutarse. */
    private function registerAsStarted(MigrationFile $file):void {
        try {
            $this->registry->add($file, MigrationState::Incomplete);
        } catch (PDOException $e) {
            if(($e->errorInfo[1] ?? null) !== self::DUPLICATE_KEY) throw $e;

            throw new MigrationException(
                'La migración "'.$file->name().'" ya está registrada; puede que otro `migrate` la esté aplicando ahora. No se ejecutó. Mira su estado con: php bin/cli.php migrate-status.',
                0,
                $e
            );
        }
    }

    /**
     * Ejecuta todas las sentencias y falla si falla cualquiera. Se recorre el resultado de cada una porque un SELECT
     * deja filas por leer, y mientras queden MySQL no admite otra consulta en la conexión: con exec() la migración
     * terminaba, pero no se podía registrar como aplicada.
     */
    private function run(string $sql):void {
        $statement = $this->pdo->query($sql);
        if($statement === false) throw new \RuntimeException('MySQL no aceptó el SQL del archivo.');

        while($statement->nextRowset()){}
        $statement->closeCursor();
    }

    private function fileWithNumber(string $number):MigrationFile {
        foreach($this->directory->files() as $file){
            if($file->number() === $number) return $file;
        }
        throw new MigrationException('Ningún archivo de migración tiene el número "'.$number.'". Escribe las tres cifras con las que empieza (por ejemplo, 015) y revisa que el archivo exista. No se cambió nada.');
    }

    private static function howToResolve(string $number):string {
        return "Puede que parte de sus cambios sí se hicieran. Revisa la base y elige una:\n"
            ."  php bin/cli.php migrate --mark-applied=".$number."   si la terminaste a mano\n"
            ."  php bin/cli.php migrate --mark-pending=".$number."   si deshiciste a mano lo que se hizo, para volver a aplicarla";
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
