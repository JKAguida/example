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

No hay build. Verificación automática: PHPStan y PHPUnit (desde 2026-12-07): el
dominio (value objects y entidades), los quince casos de uso de Auth, `CreateUserService`, los cinco
repositorios de MySQL y `TransactionManager`, la capa HTTP (`Request`, `Response`, `PayloadValidator`,
`HandlerExceptions`, `CookieManager`, `CORSMiddleware`, routers, `CheckAuthMiddleware` y los doce
controllers), los cuatro listeners de correo, el mensaje que
arma `SmtpMailer`, `PasswordHash`, el límite de intentos (`AttemptLimiter`, `AuthAttemptLimits`) y las migraciones (`Migrator` y lo que usa). De Training (desde el 2026-12-07): su dominio, sus quince casos de uso
(ejercicios, rutinas, sesiones, sesión en curso, estadísticas y progreso) con `RoutineEntriesOfOwner` y `MarkedSetsFromRequest`,
`ExerciseRepository`, `RoutineRepository`, `WorkoutRepository`, `WorkoutInProgressRepository`, `TrainingRouter` y sus quince
controllers. De Planning (spec 02, desde el 2026-12-16): su dominio, sus trece casos de uso (plantillas, semana, actividades, aplicar y
quitar, propagar), `DayTemplateRepository` y `PlannedDayRepository` (con un contrato que comparten con sus fakes), `PlanningRouter`, sus once
controllers y sus dos listeners. Del front, en Node (`composer test-frontend`): el
guard de `api.js`, el candado del refresh, el token de los enlaces, el generador de UUIDv7, el aviso de demasiados intentos, el buscador por nombre y las páginas de confirmar cuenta,
ejercicios, rutinas, entrenar y estadísticas (con el progreso y la gráfica), "Mis plantillas" y "Mi semana" (con la colocación de los
bloques, las fechas, el modelo de la semana y el detalle de una actividad), el relieve, la colocación, las texturas y el pasto del valle del juego, los shaders de su atmósfera, su generador de modelos (la base, las rocas, los pinos, las flores y piedrecitas y los cristales) y la pícara (teclas, río, animaciones, choques, cámara en tercera y primera persona y su interruptor, joystick táctil y pantalla completa). Lo demás se prueba levantando la app.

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
composer valley-assets              # regenera los modelos del valle (frontend/Games/Valley/assets/*.glb, se suben al repo)
node tests/frontend/routines.test.mjs   # uno solo

php -S localhost:8000 router-dev.php   # front y API en un solo origen: /api/... va a public/index.php y lo demás sale de frontend/

php bin/cli.php seed-roles          # antes de crear cualquier usuario; se puede repetir (guarda los que faltan)
php bin/cli.php create-admin        # interactivo
php bin/cli.php purge-expired-tokens   # para un cron (p. ej. diario): borra sesiones, tokens y contadores de intentos caducados
php bin/cli.php migrate-status      # qué migraciones están aplicadas; no escribe en la base
php bin/cli.php migrate             # pregunta por cada pendiente; opciones en docs/migraciones.md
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

- Las migraciones de `database/migrations/` se aplican con `migrate`, que pregunta una por una. En una base que ya tenía tablas,
  antes hay que registrar lo aplicado con `migrate --baseline=NNN`. La copia de seguridad (`mysqldump`) sigue siendo manual
- `ORIGIN_ONE` es el origen donde se abre la app (en desarrollo, `http://localhost:8000`): los enlaces de los correos
  se arman con ese valor, y CORS lo compara de forma exacta. Desde el 2026-12-19 el front llama a `/api` en su mismo
  origen (`router-dev.php` aquí, `deploy/virtualhost.conf` en Apache), así que CORS ya no interviene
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
  2026-12-07. En la base de este equipo están aplicadas hasta la `015`; faltan la `016`, sin la que el login da 500, y la `017` y la
  `018`, sin las que Planning da 500
- `composer.json` declara PHP ≥ 8.1 y las extensiones que se usan (`mbstring`, `openssl`, `pdo_mysql`; en
  desarrollo `curl`): `composer install` avisa si falta alguna. PHPUnit corre en UTC (`phpunit.xml`), venga
  como venga el `php.ini`

---

## Estado (resumen al 2026-12-17; la bitácora completa, con qué se probó en cada cambio, en `docs/estado.md`)

- **Auth: terminado**, con front de punta a punta. Casos de uso, repositorios, capa HTTP y listeners con tests
- **Training: entregas 1 a 10 y 11a-11c escritas**: ejercicios, rutinas, entrenar una rutina, unilaterales,
  series con repeticiones y peso, estadísticas y rachas, progreso por ejercicio, gráficas y sesión en curso
  compartida entre dispositivos. Falta la revisión del usuario
- **Falta recorrer en el navegador, con una cuenta de verdad**: la vista de perfil (`frontend/Auth/Me/`), las
  páginas de Training (entrenar en el móvil, estadísticas y gráficas, la sesión en curso entre dos
  dispositivos), confirmar la cuenta y recuperar la contraseña, el candado del refresh entre pestañas y un
  correo real (UTF-8, STARTTLS)
- **Comando de migraciones (spec 01): escrito el 2026-12-15**; falta registrar la base de este equipo
  (`migrate --baseline=015`)
- **Límite de intentos en login, registro, recuperar y reenviar: escrito el 2026-12-15** (429 `TOO_MANY_ATTEMPTS`). Falta aplicar la migración
  `016` y verlo en el navegador. Antes de publicar detrás de un proxy, leer `docs/deuda.md`
- **Planning (spec 02): escrito del 2026-12-16 al 2026-12-17** en la rama `spec-02-planning-week`: plantillas de día, "Mi semana" (un día a
  la vez con tira de semana y "Ver mes") y los cambios de una plantilla que llegan de hoy en adelante. Falta aplicar la `016`, la `017` y la
  `018` aquí y recorrerlo con una cuenta de verdad. La spec está en "Implementado" y fusionada en `main`
- **Paleta para toda la app y día legible (spec 04): escrito el 2026-12-17** en la rama `spec-04-readable-day-and-app-palette`: la paleta,
  los toasts y el bento de Planning en las trece páginas; en "Mi semana", alto mínimo, cascada en el móvil y el detalle de cada actividad.
  Falta que el usuario verifique los criterios y pase la spec a "Implementado"
- **Despliegue en Apache: en curso desde el 2026-12-19.** Hecho: el front llama a `/api` en su mismo origen y desarrollo usa
  `router-dev.php`. Falta: la copia en `/var/www/my_app`, su `.env`, los permisos de la llave, las migraciones y activar el sitio
- **El valle de cristales ("Juego", Babylon.js): entrega 1 de 4, el bioma, escrita el 2026-12-23** (reemplaza la página de prueba).
  Después, texturas generadas, sombras, postproceso y matas de pasto. Atmósfera en cuatro entregas (cielo, bruma, rayos de luz y gradación de color), escrita el 2026-12-23. La pícara en tercera persona con Havok, la primera
  persona y el táctil, escritos el 2026-12-25: las cuatro entregas están. Falta verla con una sesión iniciada y medir el rendimiento en un móvil real
- **Propuesto, sin aprobar**: la "doble progresión" en el dominio y sugerencias con una API de IA detrás de un
  puerto (choca con "sin API externa" de Training)

---

## Mapa de la arquitectura

```
src/
  Shared/
    Domain/           UUIDv7, UserTimeZone (la zona IANA del navegador y la fecha local
                      de un instante), DomainEventInterface, excepciones compartidas,
                      ExceptionContextInterface
    Application/Port/ Mailer, EventDispatcher, TransactionManager (con beginReadingLatest:
                      una sola transacción en READ COMMITTED), CookieManager, AttemptLimiter
    Application/RateLimit/ AttemptLimit, TooManyAttemptsException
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
                      Security (TokenGenerator/TokenValidator + excepciones, AuthAttemptLimits)
    Infrastructure/   Controllers (uno por ruta), Persistence, Security (JWT, Argon2id),
                      EventListener, Router, Middleware, Di
  Training/
    Domain/           Exercise, Routine (con RoutineEntries) y Workout (con WorkoutPeriod y
                      WorkoutEntry, que lleva sus CompletedSet), TrainingStats con
                      WeeklyStreak y TrainingWeek (de lunes a domingo), ExerciseProgress (estadísticas y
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
  Planning/
    Domain/           DayTemplate (con TemplateActivities) y PlannedDay (con sus
                      AppliedTemplate y PlannedActivity), ActivityDetails y TimeSlot,
                      PlanDate y PlanWeek (de domingo a sábado), OwnerId propio, eventos
                      DayTemplateUpdated y DayTemplateDeleted, repositorios (interfaces),
                      excepciones
    Application/      UseCase (Create/List/Update/Delete de DayTemplate; GetPlannedWeek;
                      Create/Update/Mark/Delete de PlannedActivity; Apply/RemoveTemplate
                      del día; SyncDaysWithTemplate y ClearDeletedTemplateFromDays, que
                      llaman los listeners), Service (ActivityDetailsFromRequest), DTO
    Infrastructure/   Controllers (uno por ruta, + DayTemplateJson, PlannedDayJson,
                      TemplateActivitiesJson), Persistence, EventListener, Router, Di

public/index.php      bootstrap HTTP
router-dev.php        router de `php -S` para desarrollo: /api a public/index.php, lo demás de frontend/
deploy/               virtualhost.conf: el sitio de Apache (front en /, API en /api)
tools/valley-assets/  generador de modelos del valle en Node, sin dependencias (PNG, .glb, surface nets, rocas, pinos, flores, cristales)
bin/cli.php           bootstrap CLI (seed-roles, create-admin, purge-expired-tokens, migrate-status, migrate)
config/auth.php       rutas de las llaves RSA
database/migrations/  SQL numerado (MySQL)
frontend/             Auth/{Register,Login,Me,...} + Training/{Exercises,Routines,Workout,Stats}
                      + Planning/{Templates,Week,shared} (shared: actividades, formulario y
                        detalle de actividad y colocación de bloques; la paleta, en shared/app.css)
                      + shared/{api,toast,error-message,form-validations,logout,link-token,uuidv7,time-zone,name-search}
                      + Games/Valley (el valle de cristales: módulos puros noise, river, terrain, layout, detail-textures,
                        terrain-mix, grass, meadow, quality, glb-reader, model-colors, pine-lod, player-input, player-anim, colliders, las cuentas de
                        follow-camera, view-toggle, touch-stick, touch-controls, fullscreen y el texto de atmosphere y godrays + piezas de Babylon, entre ellas physics y player; assets/: los .glb
                        generados y la pícara de KayKit) + lib/{babylon,havok} (Babylon.js, materiales, cargador glTF y Havok, copiados)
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
- `HandlerExceptions::$code_map`: sus excepciones (ver la nota bajo la tabla de errores, en `docs/decisiones/errores.md`)
- `public/index.php`: sus `addListener()`. También `bin/cli.php` si un comando dispara el evento, dentro de
  su `case` y no en el arranque (hoy solo `create-admin`, con `UserRegistered`)
- `database/migrations/`: siguiente número
- `phpunit.xml`: sus carpetas `tests/<Contexto>/Domain` en la suite `domain`, `Application` en
  `application` e `Infrastructure` en `integration`; y `RouterTest::knownRoutes()`: un caso con una ruta suya
  y el router que la resuelve. Hecho así con Training el 2026-12-07 y con Planning el 2026-12-16 (que además registra dos
  listeners en `public/index.php`)

---

## Decisiones de diseño

Están en `docs/decisiones/`, un archivo por tema, con lo decidido, su precio aceptado y lo descartado.
**Antes de tocar algo de un tema, leer su archivo.** En los textos movidos, "ver Decisiones → Training" remite a
`docs/decisiones/training.md`, y "Estado" o "hallazgos del lote", a `docs/estado.md`.

| Antes de… | Leer |
|---|---|
| tocar entidades, value objects o enums | `docs/decisiones/dominio.md` |
| escribir o cambiar un caso de uso, transacciones o eventos | `docs/decisiones/aplicacion.md` |
| añadir una excepción o un `code` | `docs/decisiones/errores.md` (la tabla de errores y el mapa por clase exacta) |
| tocar `Request`, controllers, `PayloadValidator` o rutas | `docs/decisiones/http.md` |
| tocar sesiones, roles, permisos o los límites de intentos | `docs/decisiones/autorizacion.md` |
| tocar el contenedor de DI | `docs/decisiones/di.md` |
| tocar `frontend/` | `docs/decisiones/frontend.md` |
| escribir tests (PHP o Node) | `docs/decisiones/tests.md` |
| cualquier cosa de Training | `docs/decisiones/training.md` |
| cualquier cosa de Planning (plantillas, "Mi semana", su paleta) | `docs/decisiones/planning.md` |
| conexión a MySQL, log, `.env`, JWT, CLI o repositorios | `docs/decisiones/infraestructura.md` |
| aplicar migraciones o montar otro equipo | `docs/migraciones.md` |
| aceptar un riesgo, o tocar algo que tiene deuda anotada | `docs/deuda.md` |
| retomar algo, o saber qué se probó y qué falta | `docs/estado.md` |
