# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Personal PHP web app to practice hexagonal architecture + DDD.

**Features planned:**
- Login / authentication
- Training routine manager
- Personal finance tracker
- Password manager (sensitive!)

**Why:** Learning exercise. Priorities: architecture correctness first, then OWASP security.
Motivación real: migrar un proyecto laboral existente de "código espagueti" a hexagonal + DDD. Por eso Auth se quiere production-ready, no de juguete.

**How to apply:** The user owns the design decisions (bounded contexts, ports, adapters, domain entities).
Propose options with their trade-offs and wait for the choice; never decide silently.

### Modo de trabajo: desarrollo asistido por IA (desde 2026-12-04; empezó en la rama `feat-to-claudio`, ya fusionada)

El usuario dirige y revisa; Claude escribe el código. Objetivo declarado: aprender a construir software y
poder demostrar sus habilidades al postularse a empresas. Lo que tiene que quedar demostrable es su
criterio (decidir, revisar, verificar), así que cada cambio debe poder explicarlo él.

- **Plan antes que código** en todo cambio que no sea trivial: qué se va a hacer, qué archivos toca y qué
  decisiones hay, cada una con sus opciones y una recomendación. Se escribe cuando lo aprueba
- **Cambios pequeños, una intención cada uno.** Al terminar, resumir qué cambió y por qué, a un nivel que
  le permita leer el diff y defenderlo en una entrevista
- **Verificar antes de dar algo por hecho**: PHPStan y ejecutar el camino real (levantar la app, probar en
  navegador). Decir qué se probó y qué no. PHPStan en verde no significa aplicación funcionando: varios
  bugs reales solo aparecieron al ejecutar
- **Respetar las decisiones ya tomadas** en este archivo y en `docs/` (arquitectura, tabla de errores, deuda
  aceptada). Si un cambio contradice una, avisar antes. Cada decisión nueva se registra en el archivo de
  `docs/decisiones/` que toque; lo hecho y probado, en `docs/estado.md`
- **Una decisión a la vez.** Las revisiones con muchos hallazgos y opciones juntas lo saturaron (2026-11-19)
- **Se trabaja en `main`, sin worktrees.** Claude no hace commits: deja los cambios sin commit y el usuario
  los revisa y hace el commit. Se descartaron los worktrees por grupo de tests: los grupos van en serie y
  todos tocan CLAUDE.md (decidido el 2026-12-07)
- Las excepciones puntuales a esa regla (lotes con `/batch`, commits y push pedidos) están en `docs/estado.md`
- Desde el 2026-12-14, skill `/worktree <requerimiento>` (`.claude/skills/worktree/`; empezó como comando en `.claude/commands/` y el usuario pidió pasarla a skill el mismo día), pedida por el usuario:
  invocarlo es el permiso explícito para trabajar en un worktree. Claude elige el nombre a partir del requerimiento,
  crea `.trees/<nombre>` con `git worktree add` (rama `<nombre>` desde HEAD), le copia `.env` y las llaves `.pem`,
  instala `vendor/` (todo eso lo hace `setup.sh`, junto a la skill) y trabaja solo dentro de esa carpeta. Solo la
  invoca el usuario (`disable-model-invocation: true`): Claude no crea worktrees por su cuenta. Sin commits, fusión, push ni borrar el worktree salvo que el
  usuario lo pida. `.trees/` va en `.gitignore`. Fuera de ese comando sigue valiendo la regla general. El commit del
  comando lo hizo Claude a petición del usuario ("haz el commit de estos cambios"), solo con sus archivos
- Conversar en español

Etapa anterior, modo tutor (Claude no escribía código): sigue en la rama `feat-to-learn`.
`feedback_tutor_mode.md` es la bitácora de esa etapa: qué derivó el usuario por su cuenta y sus patrones de
error recurrentes. Sirve como contexto, ya no como regla

---

## Comandos

No hay build ni runner de migraciones. Verificación automática: PHPStan y PHPUnit (desde 2026-12-07): el
dominio (value objects y entidades), los quince casos de uso de Auth, `CreateUserService`, los cinco
repositorios de MySQL y `TransactionManager`, la capa HTTP (`Request`, `Response`, `PayloadValidator`,
`HandlerExceptions`, `CookieManager`, `CORSMiddleware`, routers, `CheckAuthMiddleware` y los doce
controllers), los cuatro listeners de correo, el mensaje que
arma `SmtpMailer` y `PasswordHash`. De Training (desde el 2026-12-07): su dominio, sus quince casos de uso
(ejercicios, rutinas, sesiones, sesión en curso, estadísticas y progreso) con `RoutineEntriesOfOwner` y `MarkedSetsFromRequest`,
`ExerciseRepository`, `RoutineRepository`, `WorkoutRepository`, `WorkoutInProgressRepository`, `TrainingRouter` y sus quince
controllers. Del front, en Node (`composer test-frontend`): el
guard de `api.js`, el candado del refresh, el token de los enlaces, el generador de UUIDv7 y las páginas de confirmar cuenta,
ejercicios, rutinas, entrenar y estadísticas (con el progreso y la gráfica). Lo demás se prueba levantando la app.

```bash
composer install                    # dependencias + autoload PSR-4 (App\ → src/, Tests\ → tests/)
composer dump-autoload              # regenerar el autoload

vendor/bin/phpstan analyse          # nivel 7 sobre src/, public/ y bin/; hoy da "No errors"
vendor/bin/phpstan analyse src/Auth/Application/UseCase/Login.php    # un solo archivo

composer test                       # todas las suites de PHPUnit (integration necesita MySQL: ver abajo)
DB_TEST_NAME=<DB_NAME>_test_2 composer test   # otra base de tests, si otra ejecución usa la de siempre
vendor/bin/phpunit --testsuite domain                       # una suite (domain, application o integration)
vendor/bin/phpunit --testdox                                # con los nombres de los casos legibles
vendor/bin/phpunit tests/Auth/Domain/ValueObject/EmailTest.php    # un solo archivo
vendor/bin/phpstan analyse --level 7 tests   # los tests también pasan limpios (no están en phpstan.neon)

composer test-frontend              # los tests del front en Node ≥ 18 (tests/frontend/, sin npm)
node tests/frontend/routines.test.mjs   # uno solo

php -S localhost:8000 -t public     # API. El front tiene http://localhost:8000 fijo en frontend/shared/api.js
php -S localhost:3000 -t frontend   # front estático (sirve cualquier servidor con raíz en frontend/)

php bin/cli.php seed-roles          # antes de crear cualquier usuario; se puede repetir (guarda los que faltan)
php bin/cli.php create-admin        # interactivo
php bin/cli.php purge-expired-tokens   # para un cron (p. ej. diario): borra sesiones y tokens caducados
```

Puesta en marcha en un equipo nuevo (PHP ≥ 8.1 por enums y `readonly`; aquí corre 8.3):

```bash
cp .env.template .env               # el template trae solo los nombres de las claves
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 \
  -out src/Auth/Infrastructure/Security/keys/private.pem
openssl pkey -in src/Auth/Infrastructure/Security/keys/private.pem -pubout \
  -out src/Auth/Infrastructure/Security/keys/public.pem
chmod 600 src/Auth/Infrastructure/Security/keys/private.pem
```

- Las migraciones de `database/migrations/` se aplican a mano, en orden numérico, sobre MySQL
- Usar `localhost`, no `127.0.0.1`: CORS compara el origen contra `ORIGIN_ONE` de forma exacta, y los
  enlaces de los correos se arman con ese mismo valor
- `create-admin` pasa por el mismo flujo que el registro: la cuenta nace sin verificar y manda el correo de
  confirmación. Sin SMTP funcionando el admin no puede iniciar sesión
- `JWT_SECRET_WORD` sigue en `.env.template` pero ningún código la lee (el JWT es RS256 con las llaves `.pem`)
- **Tests de integración**: necesitan MySQL levantado, el `.env`, permiso para borrar y crear
  `<DB_NAME>_test` y la extensión `curl` de PHP (no está declarada en `composer.json`). Trabajan en
  `<DB_NAME>_test`, que se borra y se recrea con las migraciones en cada ejecución. El apoyo
  (`tests/Support/Database/`) se niega a tocar una base que no termine en `_test` (o lleve `_test_`) o que
  sea la de `DB_NAME`. Dos ejecuciones a la vez sobre la misma base: la segunda falla con el motivo y se
  usa otra con `DB_TEST_NAME`. También arrancan servidores `php -S` en puertos libres de `127.0.0.1`
- `composer test` termina en "OK" sin avisos (de nuevo desde el arreglo del JWT, el 2026-12-07): ningún test
  incompleto. Un bug que se encuentre y quede sin decidir se deja como test incompleto (ver Decisiones →
  Tests) y la salida lo explica
- Cada migración (qué cambia, de cuál depende, qué falla sin ella y si está aplicada en este equipo) está en
  `docs/migraciones.md`, junto con la consulta para revisar los ids de una base con datos de antes del
  2026-12-07. En la base de este equipo están aplicadas hasta la `015`
- `composer.json` declara PHP ≥ 8.1 y las extensiones que se usan (`mbstring`, `openssl`, `pdo_mysql`; en
  desarrollo `curl`): `composer install` avisa si falta alguna. PHPUnit corre en UTC (`phpunit.xml`), venga
  como venga el `php.ini`

---

## Estado (resumen al 2026-12-14; la bitácora completa, con qué se probó en cada cambio, en `docs/estado.md`)

- **Auth: terminado**, con front de punta a punta. Casos de uso, repositorios, capa HTTP y listeners con tests
- **Training: entregas 1 a 10 y 11a-11c escritas**: ejercicios, rutinas, entrenar una rutina, unilaterales,
  series con repeticiones y peso, estadísticas y rachas, progreso por ejercicio, gráficas y sesión en curso
  compartida entre dispositivos. Falta la revisión del usuario
- **Falta recorrer en el navegador, con una cuenta de verdad**: la vista de perfil (`frontend/Auth/Me/`), las
  páginas de Training (entrenar en el móvil, estadísticas y gráficas, la sesión en curso entre dos
  dispositivos), confirmar la cuenta y recuperar la contraseña, el candado del refresh entre pestañas y un
  correo real (UTF-8, STARTTLS)
- **Pospuesto por el usuario**: un comando `migrate` en `bin/cli.php`
- **Propuesto, sin aprobar**: la "doble progresión" en el dominio y sugerencias con una API de IA detrás de un
  puerto (choca con "sin API externa" de Training)

---

## Mapa de la arquitectura

```
src/
  Shared/
    Domain/           UUIDv7, DomainEventInterface, excepciones compartidas,
                      ExceptionContextInterface
    Application/Port/ Mailer, EventDispatcher, TransactionManager, CookieManager
    Infrastructure/   Http (Request, Response, HandlerExceptions, PayloadValidator,
                        CookieManager, excepciones HTTP)
                      Di (Container, ContainerConfig, SharedContainerConfig)
                      Router, Mailer, Persistence, EventDispatcher, Bootstrap,
                      Middleware (CORS, RequiresAuthenticationInterface), Exception,
                      Interfaces (HandlerInterface)
  Auth/
    Domain/           User, VerificationToken, RefreshToken, Role + sus VOs,
                      repositorios (interfaces), servicios de dominio, eventos,
                      excepciones de dominio
    Application/      UseCase (uno por intención), Service (CreateUserService), DTO,
                      Security (TokenGenerator/TokenValidator + excepciones)
    Infrastructure/   Controllers (uno por ruta), Persistence, Security (JWT, Argon2id),
                      EventListener, Router, Middleware, Di
  Training/
    Domain/           Exercise, Routine (con RoutineEntries) y Workout (con WorkoutPeriod y
                      WorkoutEntry, que lleva sus CompletedSet), TrainingStats con
                      WeeklyStreak y UserTimeZone, ExerciseProgress (estadísticas y
                      progreso calculados, no guardados), WorkoutInProgress (la sesión
                      en curso, con WorkoutStart)
                      + sus VOs (OwnerId propio, sin importar Auth), repositorios
                      (interfaces), excepciones
    Application/      UseCase (Create/List/Update/Delete de Exercise y de Routine;
                      RecordWorkout, ListWorkouts, GetTrainingStats,
                      GetExerciseProgress y Save/Get/DiscardWorkoutInProgress), Service
                      (RoutineEntriesOfOwner, MarkedSetsFromRequest), DTO
    Infrastructure/   Controllers (uno por ruta, + ExerciseJson, RoutineJson,
                      RoutineEntriesJson, CompletedSetsJson, WorkoutJson, WorkoutVersionJson,
                      WorkoutInProgressJson), Persistence, Router, Di

public/index.php      bootstrap HTTP
bin/cli.php           bootstrap CLI (seed-roles, create-admin, purge-expired-tokens)
config/auth.php       rutas de las llaves RSA
database/migrations/  SQL numerado (MySQL)
frontend/             Auth/{Register,Login,Me,...} + Training/{Exercises,Routines,Workout,Stats}
                      + shared/{api,toast,form-validations,logout,link-token,uuidv7}
tests/frontend/       tests del front en Node (run.mjs + un .test.mjs por pieza)
```

Otros documentos: `ARQUITECTURA.md` es la guía conceptual de las tres capas (qué va en cada una y por qué).
`AuthDirectories` es el boceto inicial de carpetas y ya no coincide con el código.

### Ciclo de una petición

`public/index.php` es el único punto de entrada y todo corre dentro de un solo `try/catch`:

1. `EnvironmentLoader::load()` → `ContainerConfig::create()` → `CORSMiddleware::handle()` (en `OPTIONS`
   responde y corta)
2. Se registran a mano los listeners de eventos en el dispatcher
3. `Router::resolve()`: el primer segmento de la URL (`/auth/...`) elige el router del bounded context, y
   este devuelve `{controller, middlewares?}`
4. Se ejecutan los middlewares en orden. No hay `next()`: un middleware que falla **lanza**
5. Se comprueba `RequiresAuthenticationInterface` contra `Request::userId()`
6. `$controller->execute()` arma su `Response` y la envía
7. Cualquier `Throwable` llega a `HandlerExceptions`, que lo traduce a la respuesta de error

Toda respuesta, de éxito o de error, lleva el mismo sobre JSON: `{status, code, msg, data, metadata}`.

### Lo que un bounded context nuevo toca fuera de su carpeta

- `Router::$routers`: prefijo de URL → clase del router
- `ContainerConfig::create()`: llamada al `register()` de su config de DI
- `HandlerExceptions::$code_map`: sus excepciones (ver la nota bajo la tabla de errores)
- `public/index.php`: sus `addListener()`. También `bin/cli.php` si un comando dispara el evento (hoy solo
  registra `UserRegistered`)
- `database/migrations/`: siguiente número
- `phpunit.xml`: sus carpetas `tests/<Contexto>/Domain` en la suite `domain`, `Application` en
  `application` e `Infrastructure` en `integration`; y `RouterTest::knownRoutes()`: un caso con una ruta suya
  y el router que la resuelve. Hecho así con Training el 2026-12-07

---

## Decisiones de diseño

Están en `docs/decisiones/`, un archivo por tema, con lo decidido, su precio aceptado y lo descartado.
**Antes de tocar algo de un tema, leer su archivo.** En los textos movidos, "ver Decisiones → Training" remite a
`docs/decisiones/training.md`, y "Estado" o "hallazgos del lote", a `docs/estado.md`.

| Antes de… | Leer |
|---|---|
| tocar entidades, value objects o enums | `docs/decisiones/dominio.md` |
| escribir o cambiar un caso de uso, transacciones o eventos | `docs/decisiones/aplicacion.md` |
| añadir una excepción o un `code` | `docs/decisiones/errores.md` (y la tabla de abajo) |
| tocar `Request`, controllers, `PayloadValidator` o rutas | `docs/decisiones/http.md` |
| tocar sesiones, roles o permisos | `docs/decisiones/autorizacion.md` |
| tocar el contenedor de DI | `docs/decisiones/di.md` |
| tocar `frontend/` | `docs/decisiones/frontend.md` |
| escribir tests (PHP o Node) | `docs/decisiones/tests.md` |
| cualquier cosa de Training | `docs/decisiones/training.md` |
| conexión a MySQL, log, `.env`, JWT, CLI o repositorios | `docs/decisiones/infraestructura.md` |
| aplicar migraciones o montar otro equipo | `docs/migraciones.md` |
| retomar algo, o saber qué se probó y qué falta | `docs/estado.md` |

### Manejo de errores
Tabla de decisión: cada situación → status + código + mensaje al cliente. El número de salidas
distintas determinó cuántas excepciones crear.

| Situación | status | code |
|---|---|---|
| access token vencido | 401 | ACCESS_TOKEN_EXPIRED |
| token de verificación vencido | 401 | TOKEN_EXPIRED |
| token no existe / tipo incorrecto | 401 | TOKEN_INVALID (colapsados por OWASP) |
| credenciales malas | 401 | BAD_CREDENTIALS |
| cuenta sin verificar | 401 | NOT_VERIFIED |
| email ya registrado (alta por admin y CLI; el registro público responde el 201 de siempre) | 409 | UNIQUE_EXCEPTION |
| payload incompleto | 400 | INCOMPLETE_PAYLOAD (+ campos en `data`) |
| valor inválido del cliente | 400 | INVALID_INPUT |
| ruta no encontrada | 404 | NOT_FOUND |
| ejercicio que no existe, ajeno o con el id mal escrito (Training) | 404 | NOT_FOUND (colapsados, como los tokens) |
| nombre de ejercicio que el usuario ya usa (Training) | 409 | UNIQUE_EXCEPTION |
| rutina que no existe, ajena o con el id mal escrito (Training) | 404 | NOT_FOUND |
| nombre de rutina que el usuario ya usa (Training) | 409 | UNIQUE_EXCEPTION |
| ejercicio de una entrada que no existe o es ajeno (Training) | 400 | INVALID_INPUT (colapsados) |
| sesión con fechas mal escritas o que no tienen sentido (Training) | 400 | INVALID_INPUT |
| casilla de una sesión con un valor que no vale o que no cuadra con la rutina guardada (Training) | 400 | INVALID_INPUT |
| borrar un ejercicio que está en rutinas (Training) | 409 | EXERCISE_IN_USE (+ nombres en `data.routines`) |
| sesión en curso que cambió o se descartó en otro dispositivo, u otra ya empezada (Training) | 409 | WORKOUT_CONFLICT (sin `data`) |
| seguir una sesión en curso que ya se terminó (Training) | 409 | WORKOUT_FINISHED |
| no autorizado | 403 | NOT_AUTHORIZED |
| dato corrupto / config / inesperado | 500 | CORRUPTED_DATA / BAD_CONFIGURATION / SERVER_ERROR (msg genérico + log) |

El mapa vive en `HandlerExceptions::$code_map` y se consulta por **clase exacta** (`$exception::class`):
una subclase no hereda la entrada de su padre, y toda excepción que no esté en el mapa sale como
500 `SERVER_ERROR`.

Los principios que sostienen esa tabla están en `docs/decisiones/errores.md`.

---

## Deuda técnica conocida (decidida, no olvidada)

- **Rutas opt-in (fail-open)**: una ruta nueva sin la llave `middlewares` queda pública. Se eligió
  sabiendo el riesgo; la red parcial es `RequiresAuthenticationInterface`
- **Timing enumeration** en Login, PasswordRecovery y ResendConfirmation: el camino "no existe" es mucho
  más rápido que el que verifica la contraseña o manda correo. En el registro público se cerró el
  2026-12-07 (el hash va antes de mirar el email)
- **Correo síncrono dentro de la petición**: un SMTP caído tumba el registro. Más exacto (fijado por un
  test de `RegisterUser` el 2026-12-07): la persona recibe un error, pero el commit ya pasó y su cuenta
  existe; si repite el registro le llega el aviso de cuenta existente, que enlaza a reenviar la confirmación (con el
  correo caído, email nuevo y existente dan el mismo 500). En
  `PasswordRecovery` el mismo fallo solo aparece con emails que tienen cuenta (los demás reciben 200), así
  que mientras el correo esté caído deja ver qué emails están registrados; en
  `ResendConfirmationAccountToken`, qué cuentas están sin confirmar. La salida es una cola
- **Logs de depuración**: `[DEBUG_ORIGIN]` por request, 2 `console.log` en `api.js` (uno imprime el
  access token). Se dejan a propósito durante el desarrollo
- **Fugas aceptadas a propósito** (UX > OWASP estricto): `TOKEN_EXPIRED` y "cuenta no confirmada"
    revelan que el token/la cuenta existen. Desde el 2026-12-07 "cuenta no confirmada" solo se le dice a quien
  acierta la contraseña
- **Registrarse y después entrar dice si un email tenía cuenta** (aceptado por el usuario el 2026-12-07):
  quien registra un email con su contraseña recibe al entrar `NOT_VERIFIED` si el email estaba libre y
  `BAD_CREDENTIALS` si ya tenía cuenta. Cada prueba crea una cuenta sin confirmar y manda un correo al
  buzón (el aviso de cuenta existente al dueño real), así que es lenta y se nota. Se descartaron responder
  `BAD_CREDENTIALS` a una cuenta sin confirmar (mensaje engañoso para quien no confirmó) y una respuesta
  genérica en el login (cambia lo que ve cualquiera que se equivoca de contraseña). La defensa de verdad es
  limitar las peticiones, que la app no tiene
- **Copia del perfil compartida, token por pestaña**: si dos personas usan el mismo navegador a la vez en
  dos pestañas, una puede ver el perfil de la otra mientras sus peticiones salen con su propio token. Se
  aceptó a cambio de no guardar el token en `localStorage`
- **Refresh simultáneo sin candado**: desde el 2026-12-07 las pestañas renuevan de una en una (Web Locks).
  Un navegador sin `navigator.locks`, o dos clientes que no comparten origen, siguen chocando con la
  rotación: la segunda petición **cierra todas las sesiones del usuario** (precio aceptado)


- **Navegador de mentira repetido en los tests del front**: cada `tests/frontend/*.test.mjs` monta el suyo
  (`FakeElement`, `open()`); `exercises.test.mjs`, `routines.test.mjs` y `workout.test.mjs` casi iguales.
  Candidato a un módulo en `tests/frontend/support/`
- **El cliente HTTP conoce una ruta**: el caso especial de `/auth/me` en `fetchAPI` existe porque
  "no traes access token" y "tu enlace de verificación no vale" comparten `code`. La salida limpia es un
  `code` propio para "no autenticado" en el middleware
