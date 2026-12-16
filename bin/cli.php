<?php
//php_sapi_name();   // devuelve "cli" en terminal, "cli-server"/"apache2handler"/etc. en web
if(php_sapi_name()!=="cli") exit(1);

// Las trazas no copian los argumentos de las funciones: ver public/index.php.
ini_set('zend.exception_ignore_args', '1');
ini_set('zend.exception_string_param_max_len', '0');
date_default_timezone_set('UTC');
require_once __DIR__.'/../vendor/autoload.php';

use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Infrastructure\Di\ContainerConfig;
use App\Auth\Application\UseCase\CreateAdminUser;
use App\Shared\Application\Port\EventDispatcherInterface;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Infrastructure\EventListener\SendEmailConfirmation;
use App\Auth\Application\DTO\RegisterUserRequestDTO;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Application\UseCase\SeedRoles;
use App\Auth\Application\UseCase\PurgeExpiredTokens;
use App\Shared\Infrastructure\Persistence\Migration\MigrationException;
use App\Shared\Infrastructure\Persistence\Migration\MigrationState;
use App\Shared\Infrastructure\Persistence\Migration\MigrationStatus;
use App\Shared\Infrastructure\Persistence\Migration\Migrator;

try {
    EnvironmentLoader::load();
    $container = ContainerConfig::create();

    if(!isset($argv[1])){
        fwrite(STDERR, "Sin argumentos válidos. Argumentos válidos: [ seed-roles, create-admin, purge-expired-tokens, migrate-status, migrate ].\n");      // → STDERR (errores)
        exit(1);
    }
    
    switch ($argv[1]) {
        case "seed-roles":
            // Se puede repetir: guarda solo los roles que faltan (ver SeedRoles).
            echo "Registrando los roles...\n";
            $created = $container->get(SeedRoles::class)->execute();
            if ($created === []) {
                echo "Los roles ya estaban registrados: no se guardó nada.\n";
            } else {
                echo "Roles registrados: ".implode(", ", array_map(fn(RoleType $type) => $type->value, $created)).".\n";
            }
            exit(0);
        case "purge-expired-tokens":
            // Para un cron (por ejemplo, una vez al día): borra las sesiones y los tokens de verificación
            // caducados de todos los usuarios, y los contadores de intentos cuya ventana ya pasó.
            $purged = $container->get(PurgeExpiredTokens::class)->execute();
            echo "Sesiones caducadas borradas: ".$purged->sessions()."\n";
            echo "Tokens de verificación caducados borrados: ".$purged->verificationTokens()."\n";
            echo "Contadores de intentos caducados borrados: ".$purged->attemptCounters()."\n";
            exit(0);
        case "migrate-status":
            // Solo consulta: no pregunta ni escribe en la base.
            $migrator = $container->get(Migrator::class);
            $migrations = $migrator->status();

            if ($migrator->lacksRegistry()) {
                echo "Esta base tiene tablas, pero no consta qué migraciones se le aplicaron. Archivos que hay:\n";
                foreach ($migrations as $migration) {
                    echo "  ".$migration->name()."\n";
                }
                echo baselineHelp();
                exit(0);
            }
            printMigrations($migrations);
            exit(0);
        case "migrate":
            $option = migrateOption(array_slice($argv, 2));
            $migrator = $container->get(Migrator::class);

            if ($option !== null) {
                $number = $option["number"];
                switch ($option["name"]) {
                    case "baseline":
                        $registered = $migrator->baseline($number);
                        echo "Migraciones registradas como aplicadas, sin ejecutarlas: ".$registered.".\n";
                        break;
                    case "mark-applied":
                        $migrator->markApplied($number);
                        echo "La migración ".$number." queda como aplicada.\n";
                        break;
                    case "mark-pending":
                        $migrator->markPending($number);
                        echo "La migración ".$number." queda como pendiente: `migrate` volverá a preguntar por ella.\n";
                        break;
                }
                exit(0);
            }

            $migrator->ensureNoneIsIncomplete();
            if ($migrator->lacksRegistry()) {
                fwrite(STDERR, "Esta base tiene tablas, pero no consta qué migraciones se le aplicaron: no se aplica ninguna.\n".baselineHelp());
                exit(1);
            }
            $migrations = $migrator->status();
            printMigrations($migrations);

            $pending = array_filter($migrations, fn(MigrationStatus $migration) => $migration->state() === MigrationState::Pending);
            if ($pending === []) {
                echo "No hay migraciones pendientes.\n";
                exit(0);
            }
            // Cada una la decide una persona: un `echo y |` o un cron no pueden contestar por ella.
            if (!stream_isatty(STDIN)) {
                fwrite(STDERR, "`migrate` pregunta antes de aplicar cada migración y necesita una terminal. No se aplicó ninguna.\n");
                exit(1);
            }

            $applied = 0;
            foreach ($pending as $migration) {
                if (!wantsToApply($migration->name())) continue;

                $migrator->apply($migration->number());   // si falla, lanza y no se pregunta por las siguientes
                echo "Aplicada: ".$migration->name()."\n";
                $applied++;
            }
            echo "Aplicadas: ".$applied.". Saltadas: ".(count($pending) - $applied).".\n";
            exit(0);
        case "create-admin":
            // Solo aquí: es el único comando que manda un correo, y los demás tienen que funcionar sin SMTP. Va antes
            // de preguntar nada: si falta la configuración del correo, falla ya y no con la cuenta creada.
            $dispatcher = $container->get(EventDispatcherInterface::class);
            $dispatcher->addListener(UserRegistered::class,$container->get(SendEmailConfirmation::class));

            $useCase = $container->get(CreateAdminUser::class);
            

            echo "Ingresa el nombre(s) del usuario:\n";
            $userName = stdinIsCanceled();
            

            while (trim($userName)==="") {
                echo "El nombre no puede ir vacío, vuelva a ingresar uno válido:\n";
                $userName = stdinIsCanceled();
            }
            
            echo "Ingresa los apellidos del usuario:\n";
            $lastName = stdinIsCanceled();

            while (trim($lastName)==="") {
                echo "El campo de los apellidos no puede ir vacío, vuelva a ingresar los valores:\n";
                $lastName = stdinIsCanceled();
            }
            
            
            $emailConfirm = false;
            do {
                echo "Ingresa la dirección email del usuario:\n";
                $email = stdinIsCanceled();

                while (trim($email)==="") {
                    echo "El email no puede ir vacío, vuelva a ingresar los valores:\n";
                    $email = stdinIsCanceled();
                }

                echo "El email ingresado es: ".trim($email)."¿Es correcto? (Y/n)\n";
                $confirmation = stdinIsCanceled();

                if(trim($confirmation[0])!=="N" && trim($confirmation[0])!=="n"){
                    $emailConfirm = true;
                }
            } while (!$emailConfirm);

            try {
                echo "Ingrese su contraseña\n";
                shell_exec('stty -echo');   // apagar eco
                $rawPass = stdinLineIsCanceled();   // sin recortar: ver la función
                shell_exec('stty echo');    // encender de nuevo
                echo PHP_EOL;               // el Enter del usuario no se imprimió, hazlo tú
            } finally{
                shell_exec('stty echo');
            }
            
            echo "Registrando usuario...\n";
            $registerUserRequestDTO = new RegisterUserRequestDTO(
                trim($userName),
                trim($lastName),
                trim($email),
                $rawPass
            );

            $useCase->execute($registerUserRequestDTO);
            echo "Usuario registrado correctamente.\n";
            exit(0);
        default:
            fwrite(STDERR, "Argumento no válido:\n Argumentos válidos: [ seed-roles, create-admin, purge-expired-tokens, migrate-status, migrate ].\n");      // → STDERR (errores)
            exit(1);
    }
} catch (MigrationException $e) {
    // Su mensaje ya dice qué pasó y qué hacer: la traza solo lo taparía.
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
} catch (\Throwable $th) {
    fwrite(STDERR, "algo falló al ejecutar el script:\n".$th);      // → STDERR (errores)
    exit(1);
}

/** @param list<MigrationStatus> $migrations */
function printMigrations(array $migrations):void{
    foreach ($migrations as $migration) {
        $state = match ($migration->state()) {
            MigrationState::Applied => "aplicada",
            MigrationState::Incomplete => "incompleta",
            MigrationState::Pending => "pendiente",
        };
        $warnings = [];
        if ($migration->modified()) $warnings[] = "modificada después de registrarse";
        if ($migration->fileMissing()) $warnings[] = "falta el archivo";

        echo "  ".str_pad($state, 12).$migration->name().($warnings === [] ? "" : "  (".implode(", ", $warnings).")")."\n";
    }
}

function baselineHelp():string{
    return "Si sabes cuál fue la última que se aplicó, regístralas con su número (no ejecuta ninguna):\n"
        ."  php bin/cli.php migrate --baseline=NNN\n";
}

/**
 * La opción de `migrate`, o null si no lleva ninguna. Termina el script si no se entiende: seguir como si no
 * estuviera haría otra cosa distinta de la que se pidió.
 *
 * @param list<string> $arguments lo que va detrás de `migrate`
 * @return ?array{name:'baseline'|'mark-applied'|'mark-pending', number:string}
 */
function migrateOption(array $arguments):?array{
    if ($arguments === []) return null;

    if (count($arguments) > 1 || preg_match('/\A--(baseline|mark-applied|mark-pending)=(.*)\z/', $arguments[0], $matches) !== 1) {
        fwrite(STDERR, "Opción no válida. `migrate` va solo o con una de estas opciones:\n  --baseline=NNN\n  --mark-applied=NNN\n  --mark-pending=NNN\n");
        exit(1);
    }
    return ["name" => $matches[1], "number" => $matches[2]];
}

/** Saltarse una migración pide una segunda confirmación; si no se da, se vuelve a preguntar por la misma. */
function wantsToApply(string $fileName):bool{
    while (true) {
        if (confirms("¿Aplicar ".$fileName."?")) return true;
        if (confirms("¿Seguro que quieres saltarte ".$fileName."? Las siguientes pueden depender de ella.")) return false;
    }
}

// Solo "y" o "Y" es que sí: cualquier otra respuesta, también Enter, es que no.
function confirms(string $question):bool{
    echo $question." [y/N]\n";
    return in_array(stdinIsCanceled(), ["y", "Y"], true);
}

function stdinIsCanceled():string{
    return trim(stdinLineIsCanceled());
}

// Lo tecleado tal cual, quitando solo el salto de línea del Enter. Es para la contraseña: no se recorta,
// igual que en el registro por la web. Recortada, una contraseña que empieza o acaba en espacio se
// guardaría distinta de la que se tecleó y el login la rechazaría.
function stdinLineIsCanceled():string{
    $value = fgets(STDIN);
    if($value===false){
        echo "Cancelando la ejecución del script...\n";
        exit(1);
    }
    return rtrim($value,"\r\n");
}