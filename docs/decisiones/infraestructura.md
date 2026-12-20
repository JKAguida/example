# Infraestructura y operación

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

- UTC en toda la app (`date_default_timezone_set` en ambos bootstraps) y en la BD
- **La conexión a MySQL la abre `MySqlConnection`** (`Shared/Infrastructure/Persistence/`), para la app y
  para `TestDatabase`: un cambio en ella llega a los tests. Pone la sesión en UTC (`SET time_zone =
  '+00:00'`, con un `exec` después de conectar y no con la opción de PDO para el comando inicial, que cambia de
  nombre en PHP 8.4). Las columnas son TIMESTAMP y los adaptadores mandan las fechas como texto sin zona:
  con la sesión en la zona del servidor, "12:00" (UTC para la app) se guardaba como 12:00 hora local, y en
  una fila convivían esas fechas con los `createdAt` que rellena MySQL, que sí eran el instante real. Las
  filas de antes las corrige la migración `007` con `CONVERT_TZ(col, '+00:00', 'SYSTEM')`, solo en las
  columnas que escribe la app y sin dejar que `ON UPDATE CURRENT_TIMESTAMP` toque los `updatedAt`. Se
  descartaron configurar el servidor en UTC (depende de cada equipo) y aceptarlo como deuda. Precio: la `007`
  se aplica una sola vez y junto con este código; un cliente de MySQL a mano sigue mostrando hora local
  (decidido el 2026-12-07)
- **Las trazas no copian argumentos**: ambos bootstraps fijan con `ini_set` `zend.exception_ignore_args = 1`
  (la traza no apunta ningún valor) y `zend.exception_string_param_max_len = 0` (respaldo: si alguien
  reactiva el primero, los textos salen como `'...'`; los números seguirían saliendo). Así un nombre, un
  email o un token no llega al log por la traza, venga como venga el `php.ini` del equipo. Se eligió frente
  a que `HandlerExceptions` no registre la traza, porque la traza es lo que dice dónde se rompió algo.
  Precio: **un punto de entrada nuevo tiene que repetir las dos líneas**. Si el servidor bloquea esos
  ajustes (`php_admin_value`), `ini_set` falla en silencio (decidido el 2026-12-07)
- **Una entrada del log = una línea** (CWE-117): `HandlerExceptions` escapa la entrada entera antes de
  `error_log()`, no solo la ruta: los caracteres de control salen como `\n`, `\r`, `\t` o `\xHH`, y NEL,
  U+2028 y U+2029 como `\u{…}`. Se eligió frente a limpiar solo lo que viene del cliente (método, ruta),
  porque así la garantía no depende de que una excepción futura no copie un dato del cliente en su
  mensaje. Se hace con `strtr` y una tabla fija, no con una expresión regular, que fallaría con bytes que
  no son UTF-8 válido. Precio: la traza de la excepción previa (los 500) queda en una línea larga con `\n`
  literales. Límite: la barra invertida no se escapa, así que un `\n` escrito como texto se ve igual que
  uno escapado, sin crear una línea. Descartado por ahora: el log en JSON (decidido el 2026-12-07)
- **Toda variable del `.env` se lee con `EnvironmentLoader::envOrFail()`**, que lanza
  `BadConfigurationException` (500 `BAD_CONFIGURATION`, con el nombre en el log) si falta o está vacía. Se
  comprueba donde se usa, no al arrancar. `ORIGIN_ONE` era la excepción (2026-12-07): ahora sin ella cada
  petición da 500, porque CORS la lee siempre; antes la API seguía respondiendo y solo se rompían el front y
  los enlaces de los correos. Se descartó una lista de obligatorias en los dos puntos de entrada (dos listas
  que mantener) y solo avisar en el log. CORS compara además en modo estricto, como defensa: con
  `envOrFail()` no cambia nada observable (el mutante sobrevive) (decidido el 2026-12-07)
- `.env`: `EnvironmentLoader` pasa cada línea tal cual a `putenv()`. Formato `CLAVE=valor` **sin comillas**
  aunque el valor lleve espacios (App Password de Gmail): las comillas quedarían dentro del valor.
  Comentarios solo con `#` al inicio de la línea
- Claves RSA fuera del repo (`*.pem` en `.gitignore`), en `src/Auth/Infrastructure/Security/keys/`; la
  pública se **deriva** con `openssl pkey -in private.pem -pubout`, nunca se copia el archivo
- **`JWTVerify` comprueba la llave pública al construirse**: que OpenSSL la lea, que sea RSA y que tenga al
  menos 2048 bits (`RSA_KEY_MIN_BITS`, el mínimo de Firebase, que es privado: si Firebase lo cambia, hay que
  cambiarlo aquí). Si no, 500 `BAD_CONFIGURATION`. Así una `DomainException` de Firebase al verificar ya
  solo puede venir del token (JSON mal formado, que manda cualquiera) y sale como 401 `TOKEN_INVALID`, con la
  de Firebase encadenada para el log (su mensaje no copia el token). `InvalidTokenException` acepta una previa.
  Se descartaron leer el JSON del token antes de Firebase (repite la librería, y un caso nuevo volvería a dar
  500) y distinguir por el texto del mensaje. Precio: si una versión futura de Firebase lanzara otra
  `DomainException` de configuración al verificar, saldría como 401; el detalle queda en el log
  (decidido por el usuario el 2026-12-07)
- **El access token lleva `sub`, `iat` y `exp`; `TokenValidatorInterface::verify()` devuelve solo `sub`**, lo único que se
  usa (`CheckAuthMiddleware`). `iat` sirve hoy para que Firebase rechace un token emitido en el futuro (401
  `TOKEN_INVALID`), y más adelante para invalidar los emitidos antes de un cambio de contraseña. Un token sin `iat` (los
  de antes del 2026-12-12) sigue valiendo hasta caducar. Se eligió hacer las dos cosas frente a solo dejar de leerlo o
  solo ponerlo al generar (decidido por el usuario el 2026-12-12)
- CLI en `bin/`, nunca en `public/` (raíz web). Contraseñas por entrada interactiva con eco apagado,
  no por argumento (historial de shell y `ps aux`)
- El CLI no recorta la contraseña: le quita solo el salto de línea del Enter (`stdinLineIsCanceled()`),
  para guardarla tal como se tecleó, igual que el registro por la web y que `RawPassword`. Nombre,
  apellidos y email sí se recortan (decidido el 2026-12-07)
- El CLI y los controllers invocan los mismos casos de uso: dos adaptadores primarios, un dominio
- `SmtpMailer::message(MailDTO): PHPMailer` arma el mensaje sin destinatarios y `send()` los añade de uno
  en uno, reutilizando la conexión como antes. Es público solo para probar el mensaje sin red (`preSend()` y
  `getSentMIMEMessage()`); no está en el puerto. Declara UTF-8 (`CharSet`), que es como van los textos de la
  app. Se descartó un servidor SMTP falso en los tests porque la conexión exige STARTTLS (decidido el
  2026-12-07)
- `UserRepository::save()` decide por el id: si existe, `UPDATE … WHERE userId` (sin tocar email ni
  `createdAt`); si no, `INSERT` normal. Se descartó `ON DUPLICATE KEY UPDATE` porque salta con cualquier
  clave única, también el email, y reescribía otra cuenta. Se mantuvo un solo `save()` en el puerto (no
  `add()` + `save()`) para no cambiar los cuatro llamadores ni los tests. Precio: una consulta más por
  guardado. Se descartó también "`UPDATE` y mirar las filas afectadas": MySQL cuenta 0 si los valores no
  cambian. Si el `INSERT` choca con el índice `UQK_users_email` (error 1062 en esa clave, y solo esa),
  lanza `EmailAlreadyExistsException`, la misma que `VerifyEmailExist`; el puerto lo declara. No encadena
  la `PDOException`: su mensaje copia el email y `HandlerExceptions` registra la previa también en los 4xx
  (decidido el 2026-12-07)
- `RefreshTokenRepository::markAsRotated()` es un solo `UPDATE … SET rotatedAt = :at WHERE tokenId = :id
  AND rotatedAt IS NULL` y devuelve si cambió una fila. InnoDB bloquea la fila: la segunda transacción espera
  a la primera y después ya no la encuentra sin marcar. Se eligió frente a `SELECT … FOR UPDATE` porque el
  puerto habla de dominio ("márcala si nadie lo hizo") y no de bloqueos, y el fake lo cumple con un `if`
  (decidido el 2026-12-07)
- `RefreshTokenRepository::save()` solo inserta: una sesión guardada no se reescribe (la clave primaria
  rechaza la repetida; el fake también) y la marca la pone `markAsRotated()` (2026-12-07). `deleteExpired()` recibe el "ahora" desde PHP (la caducidad la decide PHP, no `NOW()`) y borra por clave
  primaria: el `DELETE` por `userId` producía deadlocks entre dos renovaciones simultáneas (decidido el
  2026-12-07)
- **`tokenValue` se compara exacto y es único** (migración `008`): `utf8mb4_0900_bin`, que compara bytes y
  no rellena con espacios (con `utf8mb4_bin`, PAD SPACE, "valor " encontraba "valor"). Se mantiene utf8mb4 y
  no ascii para no mezclar juegos de caracteres con lo que manda el cliente. El índice único sirve para
  buscar (antes se recorría la tabla) y para que dos tokens no compartan valor; los fakes no copian esa regla
  porque con 32 bytes aleatorios no ocurre (decidido el 2026-12-07)
- `deleteAllExpired()` (de los dos repositorios de tokens) lee los ids caducados y los borra por clave
  primaria en tandas de 500, como `deleteExpired()`: un `DELETE` por fecha, sin índice, bloquearía cada
  fila que recorre, también las sesiones que otra petición está renovando (decidido el 2026-12-07)
- Experimento planeado: MySQL en un equipo y PostgreSQL en otro. Nota: las migraciones **ya no son
  portables** (`ENGINE=InnoDB`, `UNIQUE KEY`) — la arquitectura aísla el dominio, no el SQL
- **Migraciones con `migrate-status` y `migrate`** (`Shared/Infrastructure/Persistence/Migration/`; decidido por el usuario en
  `specs/01-migrate-command.md`, escrito el 2026-12-15). Lo aplicado se guarda en `schema_migrations`, que crea el propio comando:
  - **Sin caso de uso ni puertos**: archivos SQL y tablas son detalle técnico, sin regla de negocio. `bin/cli.php` solo lee argumentos,
    pregunta e imprime; las reglas están en `Migrator`. Precio: se prueba contra MySQL, sin fakes
  - **Una base que ya existía se marca a mano** con `--baseline=NNN`. Se descartaron deducirlo del esquema (la `007` solo cambia datos) y
    dar todas por aplicadas (un equipo atrasado se saltaría migraciones en silencio). `schema_migrations` no cuenta como tabla al
    decidir si la base está vacía: si falla la primera migración y se devuelve a pendiente, la base sigue vacía
  - **Se pregunta por cada una** y saltarla pide una segunda confirmación. La saltada sigue pendiente, sin otro estado. Sin terminal se
    niega: un `echo y |` no puede decidir
  - **La fila se guarda antes de ejecutar, como incompleta**. Si el SQL falla o el proceso muere, consta que se empezó y nada más se
    aplica hasta resolverla. Se descartó reintentar sola: puede chocar con lo ya creado o mover otra vez las fechas de la `007`. No hay
    transacción alrededor del SQL porque MySQL confirma solo cada `CREATE` y `ALTER`
  - **Un archivo modificado después de registrarse avisa y no bloquea** (SHA-256). Precio: corregir un comentario también avisa
  - **El SQL se ejecuta con `query()` y se recorren todos los resultados**, no con `exec()`: un `SELECT` deja filas por leer y MySQL rechaza
    la consulta siguiente, así que la migración terminaba y quedaba incompleta
  - `TestDatabase` comparte solo el listado (`MigrationDirectory`): un fallo al registrar o aplicar no tumba los demás tests
  - `--mark-applied` se niega si el archivo ya no existe (no hay checksum que guardar); `--mark-pending` no lo necesita (decidido el 2026-12-15)
- **El listener del correo se registra solo en `create-admin`**, al principio de su `case`: construirlo exige las variables SMTP, y los demás
  comandos tienen que funcionar sin ellas. Sin SMTP, `create-admin` falla antes de preguntar nada (2026-12-15)
- **`AttemptLimiter` suma y lee el contador en una sola sentencia** (`INSERT … ON DUPLICATE KEY UPDATE` con `LAST_INSERT_ID(expr)`): leer y
  después sumar dejaría pasar de más con peticiones simultáneas. `ON DUPLICATE KEY UPDATE` es seguro aquí porque `attempt_counters` solo
  tiene una clave única. La hora la pone PHP. La clave es un SHA-256 de qué se limita y a quién: el email y la ip no quedan escritos, pero
  no es anonimato (quien tenga la tabla y un email puede calcular su clave) (2026-12-15)
- **`AttemptLimiter::clear()` caduca la fila en vez de borrarla.** Con un `DELETE`, varias peticiones contando a la vez en esa fila se
  bloqueaban entre sí (error 1213) y el login habría respondido 500. La fila la borra después `purge-expired-tokens`. Ese borrado
  podría chocar igual si coincide con varias peticiones sobre un contador ya caducado; es tan raro que se descartó reintentar (2026-12-15)
- **`beginReadingLatest()`: una transacción en `READ COMMITTED`, solo donde hace falta.** La conexión sigue en `REPEATABLE READ`: la primera
  lectura hace una foto y las siguientes la repiten. Aplicar una plantilla bloquea primero la plantilla y después el día, y con la foto leía
  el día atrasado: una actividad marcada como hecha entre los dos bloqueos se perdía. El método pone el nivel con `SET TRANSACTION`, que
  MySQL aplica solo a la transacción siguiente. Lo usa quien bloquea una cosa y después lee otra para escribirla
  - Se descartó cambiar el nivel de toda la conexión, que es una sola para toda la app. Comprobado: editar un ejercicio mientras otra
    petición lo borra lo volvía a crear, y dos enlaces de recuperar contraseña pedidos a la vez quedaban válidos los dos
  - Se descartó bloquear todo antes de cualquier lectura: una lectura nueva puesta delante devolvería el fallo sin avisar
  - Precio: hay que acordarse de usarlo. Lo vigila `ApplyTemplateWhileTheDayChangesTest`, con dos conexiones (decidido el 2026-12-16)
- **Front y API en un solo origen, con la API bajo `/api`** (2026-12-19). El prefijo se quita antes de llegar a la aplicación: tanto
  `router-dev.php` como la `RewriteRule` de `deploy/virtualhost.conf` entregan la ruta sin `/api` en `PATH_INFO`, que `Request` lee antes
  que `REQUEST_URI`. Ni `Request` ni los routers saben del prefijo
  - Se descartó que `Request` lo recorte leyendo una variable de entorno (así lo hace el almacén): aquí bastaba con `PATH_INFO`
  - `router-dev.php` se niega a correr fuera de `php -S`, y fuera de `frontend/` no sirve nada (`realpath()` y comparar el comienzo)
  - **CORS se queda sin uso real**: con un solo origen el navegador no lo necesita. `CORSMiddleware` sigue en cada petición y `ORIGIN_ONE`
    sigue haciendo falta para los enlaces de los correos. Quitarlo es otra decisión, sin tomar
  - Los tests de integración siguen levantando la API sola, con `-t` y sin prefijo: ese camino no cambió
- **Despliegue en Apache: un vhost propio en el puerto 8443**, en `deploy/virtualhost.conf` (2026-12-19). Archivo propio en
  `sites-available` y no dentro del del almacén: se activa, se desactiva y falla por separado, con sus logs
  - Por puerto y no por nombre: en la red local no hay DNS, y un nombre habría que darlo de alta en cada dispositivo
  - El código desplegado va en `/var/www/my_app`, una copia aparte de la carpeta de trabajo y **fuera de `/var/www/html`**, que es la
    raíz del puerto 80: dentro, `.env`, las llaves y `.git` tendrían URL. Solo `frontend/` y `public/` quedan publicadas
  - Las reglas van en el vhost con `AllowOverride None`, sin `.htaccess`
