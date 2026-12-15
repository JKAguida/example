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
- **Respetar las decisiones ya tomadas** en este archivo (arquitectura, tabla de errores, deuda aceptada).
  Si un cambio contradice una, avisar antes. Registrar aquí cada decisión nueva que tome
- **Una decisión a la vez.** Las revisiones con muchos hallazgos y opciones juntas lo saturaron (2026-11-19)
- **Se trabaja en `main`, sin worktrees.** Claude no hace commits: deja los cambios sin commit y el usuario
  los revisa y hace el commit. Se descartaron los worktrees por grupo de tests: los grupos van en serie y
  todos tocan CLAUDE.md (decidido el 2026-12-07)
- Excepción del 2026-12-07, pedida por el usuario con `/batch`: un lote de 8 ramas en worktrees, con
  commits de Claude en ramas locales sin subir. Ninguna rama tocó CLAUDE.md: las notas se juntaron después
  en `main`. Las fusionó Claude en `main` a petición del usuario. No cambia la regla general de arriba
- Excepción del 2026-12-07, pedida por el usuario para Training: un worktree,
  `.claude/worktrees/training-ejercicios`, en la rama `feat/training-ejercicios`, que sale del `main` local.
  Es el único worktree abierto, así que CLAUDE.md se actualiza en él. Al terminar la entrega 1 el usuario
  pidió a Claude el commit en la rama y la fusión en `main` (2026-12-07). Tampoco cambia la regla general
- Excepción del 2026-12-07, pedida por el usuario ("un worktree con todos los pendientes, une todo en `main` y
  haz el push"): worktree `.claude/worktrees/training-rutinas`, rama `feat/training-rutinas` desde `main`, un
  commit de Claude por bloque (guard, deuda, rutinas backend, rutinas front, CLAUDE.md), fusión directa en
  `main` y `git push origin main` solo si el remoto no se había movido. Es la primera vez que Claude sube a
  `main`, y solo con ese permiso explícito. Tampoco cambia la regla general
- Excepción del 2026-12-07, pedida por el usuario ("tú haz el commit y el push") para la entrega 4 de Training,
  escrita en `main` sin worktree: commits de Claude por bloque (backend, front, CLAUDE.md) y `git push origin
  main`. El 2026-12-08 lo pidió otra vez para el arreglo del descanso (un commit y push). Tampoco cambia la
  regla general
- Excepción del 2026-12-12, pedida por el usuario con `/batch` para las entregas 9 y 10 de Training: tres agentes,
  cada uno en su worktree, con commit, push de su rama y un PR (#17 backend del progreso, #16 tabla, #15 gráfica).
  Ninguna rama tocó CLAUDE.md. Los fusionó Claude en GitHub a petición del usuario ("FUSIONALOS"), con commits de
  fusión y en ese orden. Conectar la gráfica a la tabla, el arreglo del `iat` y estas notas se hicieron después en
  `main`; el usuario pidió a Claude su commit y el push ("haz el commit y el push"): un commit por bloque. Tampoco
  cambia la regla general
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
- **Migración `006`** (2026-12-07): añade `rotatedAt` a `refresh_tokens`. Sin ella el login y el refresh dan
  500. Aplicada en la base de este equipo el 2026-12-07
- **Migración `007`** (2026-12-07): corrige las fechas que la app escribió con la sesión de MySQL en la zona
  del servidor. **Una sola vez y junto con el código que conecta en UTC** (`MySqlConnection`): aplicada dos
  veces, o con el código viejo, mueve las fechas. Sin ella el código nuevo funciona, pero las fechas guardadas
    antes quedan corridas el desfase del servidor (aquí 6 h: las sesiones viven 6 h de más). Aplicada en la
  base de este equipo el 2026-12-07
- **Migración `008`** (2026-12-07): `tokenValue` de `refresh_tokens` y `verification_tokens` pasa a
  comparación exacta (`utf8mb4_0900_bin`) con índice único. Independiente de la `007`. Sin ella todo
    funciona, pero buscar un token recorre la tabla y lo encuentra escrito en mayúsculas. Aplicada en la base
  de este equipo el 2026-12-07
- **Migración `009`** (2026-12-07): crea `training_exercises` ("Mis ejercicios"). Sin ella las rutas de
  `/training/` dan 500. Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día)
- **Migración `010`** (2026-12-07): crea `training_routines` y `training_routine_entries`. Va después de la
  `009` (sus entradas apuntan a `training_exercises`). Sin ella las rutas de rutinas y **borrar un ejercicio**
  dan 500 (`DeleteExercise` pregunta a las rutinas). Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día). Con
  ella, MySQL no deja borrar a mano una cuenta que tenga rutinas (error 1451): antes hay que borrar sus
  rutinas (ver Decisiones → Training)
- **Migración `011`** (2026-12-07): crea `training_workouts` (sesiones de entrenamiento). Va después de la `010`
  (apunta a `training_routines`). Sin ella entrenar una rutina da 500 al guardar y al pedir las últimas
  sesiones. Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día)
- **Migración `012`** (2026-12-11): añade `unilateral` a `training_exercises` (`TINYINT(1) NOT NULL DEFAULT 0`:
  los ejercicios que ya había quedan bilaterales). Va después de la `009`. Sin ella todas las rutas de ejercicios y
  de rutinas dan 500 (el adaptador lee la columna). Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día)
- **Migración `013`** (2026-12-12): crea `training_workout_entries` (la copia de cada entrada de la rutina en una
  sesión) y `training_workout_sets` (las series hechas, con su lado y sus repeticiones). Va después de la `011` y la
  `012`. Sin ella guardar una sesión y pedir las últimas dan 500. Las sesiones guardadas antes no tienen entradas y
  la página las pinta sin desplegable. Con ella, borrar un ejercicio deja sus entradas de sesión sin `exerciseId`
  (`SET NULL`), con su nombre. Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día)
- **Migración `014`** (2026-12-12): añade `weightKg` (`DECIMAL(6,2) NULL`) a `training_workout_sets`, el peso que se
  levantó en cada serie. Va después de la `013`. Sin ella guardar una sesión y pedir las últimas dan 500. Las series
  guardadas antes quedan sin peso. Aplicada en la base de este equipo el 2026-12-14 por Claude, a petición del usuario, con una copia de seguridad antes (`mysqldump`); comprobado después leyendo con los casos de uso reales (ejercicios, rutinas, sesiones, estadísticas y progreso), sin errores
- **Migración `015`** (2026-12-14): crea `training_workouts_in_progress` (la sesión en curso, una por usuario: índice único
  en `ownerId`) y `training_workout_in_progress_sets` (sus casillas marcadas). Va después de la `014`. Sin ella **terminar
  una rutina da 500** (`RecordWorkout` mira la sesión en curso) y también las tres rutas de `/training/workouts/in-progress`.
  Borrar la rutina o la cuenta borra su sesión en curso (`CASCADE`); el `exerciseId` de las casillas no tiene clave
  foránea, así que un ejercicio se puede borrar igual. Aplicada en la base de este equipo el 2026-12-14 por Claude, a
  petición del usuario, con una copia de seguridad antes (`mysqldump`, en `~/jkapp-backups/`); comprobado después leyendo
  con los casos de uso reales (ejercicios, rutinas, sesiones, estadísticas, progreso y sesión en curso), sin errores
- `composer.json` declara PHP ≥ 8.1 y las extensiones que se usan (`mbstring`, `openssl`, `pdo_mysql`; en
  desarrollo `curl`): `composer install` avisa si falta alguna. PHPUnit corre en UTC (`phpunit.xml`), venga
  como venga el `php.ini`
- Si el equipo usa una base que **ya tiene datos de antes del 2026-12-07**, revisar los ids: desde ese día
  `UUIDv7::fromString()` solo acepta v7 canónicos, y uno distinto da 500 al cargarse. Cada fila debe salir
  en 0 (consulta probada en MySQL 8.4; con la expresión en una variable `@v7` falla por mezcla de collations):

```sql
SELECT 'users.userId' AS columna, COUNT(*) AS fuera_de_regla FROM users WHERE NOT REGEXP_LIKE(userId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'roles.roleId', COUNT(*) FROM roles WHERE NOT REGEXP_LIKE(roleId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'user_roles.roleId', COUNT(*) FROM user_roles WHERE NOT REGEXP_LIKE(roleId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'user_roles.userId', COUNT(*) FROM user_roles WHERE NOT REGEXP_LIKE(userId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'verification_tokens.tokenId', COUNT(*) FROM verification_tokens WHERE NOT REGEXP_LIKE(tokenId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'verification_tokens.userId', COUNT(*) FROM verification_tokens WHERE NOT REGEXP_LIKE(userId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'refresh_tokens.tokenId', COUNT(*) FROM refresh_tokens WHERE NOT REGEXP_LIKE(tokenId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'refresh_tokens.userId', COUNT(*) FROM refresh_tokens WHERE NOT REGEXP_LIKE(userId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c');
```

---

## Estado (último commit: 2026-12-12)

**Bounded Context Auth — TERMINADO.** Identidad, roles y autorización completos, con frontend funcionando end-to-end.

```
Registro + confirmación por email + reenvío     ✓
Login (rehash silencioso, cuenta verificada)     ✓
Logout / LogoutAll (idempotente, por cookie)     ✓
Refresh con rotación y detección de reutilización ✓
Recuperación y cambio de contraseña              ✓
Roles: entidades, repos, seed y CLI de admin     ✓
Verificación de JWT + middleware de auth         ✓
RegisterUserWithRole (admin crea usuarios)       ✓
Interceptor 401 en el frontend                   ✓
GET /auth/me (datos del usuario + roles)         ✓
PHPStan nivel 7 sin errores                      ✓
```

**Primera vista protegida del front (`frontend/Auth/Me/`) — escrita, falta la revisión del usuario.**

- Hecho: componentes `jk-header`, `jk-footer` y `jk-navigation`, y el guard `me()` en `frontend/shared/api.js`
- Falta: que el usuario recorra el ciclo con su cuenta contra la API real. Todo lo que depende de una
  sesión iniciada solo se probó contra una API falsa, porque Claude no tiene cuenta. `jk-navigation` enlaza
  "Mis ejercicios", "Mis rutinas" y, desde el 2026-12-12, "Estadísticas" (era un enlace de relleno, `#`)
- Hecho el 2026-12-05: estilos del header, footer y perfil, con menú de hamburguesa por debajo de 768px
- Hecho el 2026-12-05: `me.js` pinta nombre, apellidos, email y roles en `<main>`
- Hecho el 2026-12-05: tras un login correcto se va a `/Auth/Me/me.html` (constante `HOME_PAGE` en
  `login.js`, la misma que usa el guard del login); botón "Cerrar sesión" en `jk-header`, que llama a
  `logout.js`. Con eso el ciclo entrar → perfil → salir ya se puede recorrer
- Hecho el 2026-12-05, los cuatro pendientes del guard (ver Decisiones → Frontend): valida la copia
  guardada, devuelve siempre un estado, el login tiene su guard (`hasSession()`) y `refresh()` solo informa
- Hecho el 2026-12-07, los dos casos del guard que quedaban (ver Decisiones → Frontend): un 500 o el
  servidor caído durante el refresh ya no cierran la sesión de la pestaña (solo un 401), y un 401 repetido
  justo después de renovar manda al login. Probado en Node con un servidor falso
  (`tests/frontend/api-guard.test.mjs`) y mutaciones; no en un navegador

**En curso (desde 2026-12-07): tests automatizados del backend.** PHPUnit 12 instalado. Con tests: todos
los value objects de Auth y `UUIDv7` de Shared (también los enums `RoleType` y `TokenType` desde que tienen
`fromString()`, el 2026-12-07) y las cuatro entidades. De `VerificationToken`, el orden tipo → caducidad de `ensureTokenValid()`
(un token caducado y del flujo equivocado debe salir como `TOKEN_INVALID`); de `User`, que `register()`
deja un solo `UserRegistered`, que `pullDomainEvents()` vacía la lista y que los cambios mueven
`updatedAt` y no `createdAt`. Casos de uso (suite `application`, con dobles a mano: ver Decisiones →
Tests): hechos `AccountConfirm`, `Login` y `Refresh`. De `Login` queda fijado que "email inexistente" y
"contraseña incorrecta" salen con la misma excepción y el mismo mensaje, la cookie (`httpOnly`, `secure`,
`SameSite=Lax`, 7 días), el rehash silencioso y que una cookie fallida borra la sesión. De `Refresh`, la rotación: la sesión vieja queda marcada como usada (hasta el 2026-12-07 se borraba), la nueva lleva el navegador y la ip de la petición, y un refresh token
ya usado no vuelve a servir. De `Logout`, que es idempotente y cierra solo la sesión de ese navegador (salvo con una cookie ya usada:
entonces todas las del usuario); de
`LogoutAll`, que cierra todas las del usuario de la cookie y ninguna de otro (el IDOR que se cerró), que
también es idempotente y que borra la cookie al final. De `CreateUserService`, qué deja una cuenta nueva:
sin confirmar, contraseña hasheada, token de confirmación, solo el rol base y el evento `UserRegistered`
pendiente. De `RegisterUser`, lo suyo: una transacción, el evento una sola vez y después del commit, y
rollback sin aviso si algo falla. De `RegisterUserWithRole`, la autorización fina: solo un admin crea
cuentas, el permiso se mira antes que el rol pedido, un rol que no existe es error del cliente, y el rol
pedido se suma al base dentro de la misma transacción, sin repetirlo si es el propio rol base. De
`CreateAdminUser` (el CLI `create-admin`), que la cuenta lleva el rol de admin además del base, que sin
el rol de admin guardado falla antes de abrir la transacción y que manda el mismo aviso que un registro.
De `PasswordRecovery`, que un email sin cuenta no hace nada y no falla (misma respuesta que uno con
cuenta), que el token nuevo sustituye al anterior sin tocar el de confirmación ni los de otros usuarios,
que el aviso lleva el token guardado y que una cuenta sin confirmar también puede pedirlo (así estaba;
quedó fijado tal cual). Probado en una copia de la API: un email sin cuenta da 200 con el mensaje de
siempre y uno mal escrito 400 `INVALID_INPUT`, sin tokens nuevos en la base. No se probó con un email
que tiene cuenta (mandaría un correo). De `VerifyResetPasswordToken`, que solo mira (el token no se
gasta, porque después sirve para `ResetPassword`) y sus tres rechazos: no existe, es de otro flujo o
caducó. Probado en una copia de la API: un token que no existe da 401 `TOKEN_INVALID` y sin el
parámetro 400 `INCOMPLETE_PAYLOAD`. De `ResetPassword`, que en una transacción guarda la contraseña
nueva, gasta el token y cierra todas las sesiones del usuario (y ninguna de otro); que el token se mira
antes que la contraseña; que una contraseña que no cumple la regla no gasta el token; y que no cambia
nada más de la cuenta salvo confirmarla (hasta el 2026-12-07 una sin confirmar seguía sin confirmar).
Probado en una copia de la API con un token que no existe: 401 `TOKEN_INVALID`, también con una
contraseña corta. No se probó un cambio de contraseña real por HTTP (haría falta un token, y pedirlo
manda un correo). Límite conocido: cerrar las sesiones borra los refresh tokens, pero un access token
ya emitido sigue valiendo hasta que caduca (15 minutos). De `ResendConfirmationAccountToken`, que solo
hace algo con una cuenta sin confirmar (un email sin cuenta o una cuenta ya confirmada no hacen nada y
no fallan), que el token nuevo sustituye al anterior sin tocar el de recuperación ni los de otros
usuarios y que el aviso lleva el token guardado. Probado en una copia de la API: un email sin cuenta y
la cuenta ya confirmada dan el mismo 200, uno mal escrito 400 `INVALID_INPUT`, sin tokens nuevos ni
correos. No se probó con una cuenta sin confirmar (no hay ninguna, y mandaría un correo). De `GetUser`,
que devuelve nombre, apellidos, email y roles (por su valor) del usuario del token y no de otro, y que
un id sin cuenta sale como `TOKEN_INVALID`. Ejecutado con los repositorios reales, solo lectura: los
datos coinciden con los guardados y salen los dos roles; `/auth/me` sin token da 401 `TOKEN_INVALID`.
No se probó `/auth/me` con un access token real.

**Con eso los trece casos de uso de Auth tienen tests** (2026-12-07; quince desde `SeedRoles` y
`PurgeExpiredTokens`, también con tests). El mismo día, el lote de 8 ramas
añadió tests de los repositorios de MySQL (con tests de contrato fake ↔ adaptador), de la capa HTTP y de
los listeners de correo. Sin tests automáticos quedan (`JWTGenerate` y `JWTVerify` ya los tienen, desde el 2026-12-12 y el 2026-12-07): el envío
de `SmtpMailer` (el mensaje que arma sí tiene, desde el 2026-12-07), el `EventDispatcher`, el contenedor de DI, `EnvironmentLoader`, `bin/cli.php` y el arranque real
(`public/index.php`: probarlo pide decidir antes cómo apunta la app a la base de tests y a un correo falso,
porque `EnvironmentLoader` siempre lee el `.env`).

**Lote del 2026-12-07: hallazgos vistos.** Desde el 2026-12-07 no queda ninguno sin decidir: abajo, lo
pospuesto y lo hecho.

- Pendiente, pospuesto por el usuario el 2026-12-07: **un comando `migrate` en `bin/cli.php`** que aplique
  `database/migrations/` en orden y apunte las aplicadas (tabla `schema_migrations`). Primera decisión
  abierta: cómo sabe por dónde empezar en una base que ya existe sin esa tabla. Opción recomendada: marcarlo a
  mano una vez (`migrate --baseline=006`); deducirlo del esquema no sirve para la `007`, que cambia datos, y dar
  por aplicadas todas se saltaría la `007` en silencio. Límite de MySQL: un `CREATE`/`ALTER` no se deshace con
  una transacción

- Hecho el 2026-12-07, lote "solucionalo todo" (el usuario pidió cerrar la lista para pasar a features nuevas;
  cada opción la eligió Claude con su recomendación). Tests primero en cada punto y mutaciones detectadas:
  - **Dos pestañas que renuevan a la vez ya no cierran todo**: candado entre pestañas en `api.js` (ver
    Decisiones → Frontend). Probado en Node con un servidor falso que rota como el real: antes la segunda
    pestaña mandaba la cookie usada y quedaban cero sesiones; después las dos siguen dentro. **Falta en un
    navegador**: dos pestañas de la app, cerrar el navegador y restaurarlas pasados 15 minutos
  - **Recargar las páginas de los enlaces ya no pierde el token** (confirmar cuenta y cambiar contraseña):
    `frontend/shared/link-token.js` (ver Decisiones → Frontend). Probado en Node (17 casos). **Falta en un
    navegador**: abrir el enlace, recargar y terminar el flujo
  - **El registro tarda lo mismo con un email nuevo que con uno registrado**: el hash va antes de mirar el
    email (ver Decisiones → Aplicación). Medido en una copia de la API con el correo apagado: antes 153 ms
    frente a 2 ms; después 149 ms frente a 146 ms
  - **Limpieza global de tokens caducados**: `purge-expired-tokens` en el CLI (caso de uso
    `PurgeExpiredTokens`). Ejecutado en una copia con su propia base: 2 sesiones y 1 token borrados, la
    sesión usada y vigente se queda; repetido, 0 y 0
  - **Migración `008`**: comparación exacta e índice único en `tokenValue` de las dos tablas de tokens. Los
    dos tests que fijaban la comparación sin mayúsculas pasan a afirmar la exacta. Aplicada en la base de
    este equipo el 2026-12-07 por el usuario; comprobado después leyendo: collation e índice único en las
    dos tablas
  - **`RefreshTokenRepository::save()` solo inserta**: se fue el `ON DUPLICATE KEY UPDATE` con `VALUES()`
    (en desuso en MySQL 8.4) y `RefreshToken::markAsRotated()`, que ya solo usaban los tests. Guardar dos
    veces la misma sesión falla en el adaptador y en el fake (test de contrato nuevo)
  - **`CheckAuthMiddleware` sigue el RFC 6750**: `Bearer`, uno o más espacios, el token y nada más (ver
    Decisiones → HTTP)
  - **`seed-roles` se puede repetir**: caso de uso `SeedRoles`, que guarda solo los roles que faltan.
    Ejecutado dos veces en una copia con su propia base: la segunda dice que ya estaban y sale con 0
  - **Entorno**: `composer.json` declara PHP y extensiones (solo cambió el hash y la plataforma de
    `composer.lock`); `phpunit.xml` fija UTC (`TestsRunInUtcTest` falla con otra zona en el `php.ini`);
    tildes en los mensajes del log y dos erratas del CLI ("apelidos", "ejeción")
  - **Dos ejecuciones de los tests a la vez**: comprobado que la segunda falla al momento con el motivo y
    no toca la base, y la primera termina en verde. Se mantiene así (ver Decisiones → Tests)
- Hecho el 2026-12-07: **el texto plano de los correos lleva los enlaces.** Era una frase suelta sin enlace
  ("…para poder usa el sistema"), así que un cliente que solo muestra texto no podía confirmar ni recuperar la
  cuenta. Ahora los cuatro listeners escriben en el texto plano lo mismo que en el HTML, con cada enlace en su
  línea, y cierran con una frase (no con el enlace) porque `SmtpMailer` añade " - JKApp" al final. Tests
  primero: en cada listener, el texto plano lleva los mismos enlaces que el HTML y en el mismo orden. No se
  mandó un correo real (2026-12-07)
- Hecho el 2026-12-07: **la sesión de MySQL va en UTC.** Estaba en la del servidor (`SYSTEM`, CST): la app
  escribía "12:00" queriendo decir UTC y se guardaba el instante 18:00 UTC. Ahora conecta `MySqlConnection`,
  compartida con los tests (se cierra la deuda de `TestDatabase` copiando el DSN), y la migración `007`
  corrige lo guardado (ver Decisiones → Infraestructura). Tests primero: el último incompleto
  (`StoredDatesTest`) pasa sin marca, más `MySqlConnectionTest` y `StoredDatesMigrationTest`, que escribe
  filas como antes y aplica la `007` como a mano. Dos mutantes equivalentes en este servidor: quitar el
  charset del DSN (MySQL 8 ya usa utf8mb4) y el `SET` de la `007` (con desfase fijo da lo mismo). Probado en
  una copia con su propia base: con 001-006 y el código viejo, fechas corridas 6 h y la sesión caducando a
  los 7,2 días; tras la `007` y el código nuevo, desfase 0 y 7,0 días, la cookie del login de antes sigue
  renovando y ningún 500. Aplicada en la base de este equipo el 2026-12-07 por el usuario; comprobado
  después leyendo: la sesión guardada caduca a los 7,00 días de su `createdAt`
- Hecho el 2026-12-07: erratas de los mensajes que ve el usuario: "Inicio de sessión exitoso" (login),
  "recibiras" (reenviar confirmación), y "intente mas tarde" y "El usuario ya esta registrado" (tabla de
  errores). Tests primero: los dos incompletos dejaron de estarlo y los cuatro fallaron con el texto viejo. El
  front decide por el `code` y ningún archivo suyo compara estos textos. Quedan sin tilde algunos mensajes
  que solo van al log ("no esta definida") (2026-12-07)
- Hecho el 2026-12-07: **sin `ORIGIN_ONE` la app ya no sigue como si nada.** Se leía con `getenv()` a secas
  en `CORSMiddleware` y en los 4 listeners de correo: CORS mandaba `Access-Control-Allow-Origin` vacío (no
  autorizaba a nadie) y los enlaces de los correos salían sin el dominio. Ahora los 5 sitios usan
  `EnvironmentLoader::envOrFail()`, como las demás variables (ver Decisiones → Infraestructura). Tests
  primero: los dos incompletos de CORS pasaron a afirmar el 500, y cada listener tiene su caso sin la
  variable (falla y no manda correo). Probado en una copia de la API con su propia base, antes y después: sin
  `ORIGIN_ONE`, `/auth/me` pasa de 401 a 500 `BAD_CONFIGURATION` con la variable nombrada en el log; con ella,
  igual que antes. No se probó `create-admin` sin la variable (escribiría en la base)
- Hecho el 2026-12-07: un `roleType` o `tokenType` que el código no conoce, guardado en la base, salía como
  `ValueError` (500 `SERVER_ERROR`, y en el log `"jefe_role" is not a valid backing value…`). Ahora sale como
  500 `CORRUPTED_DATA`, como cualquier dato corrupto: los enums tienen `fromString()` para lo guardado y los
  tres repositorios que los leen (`RoleRepository`, `UserRoleRepository`, `VerificationTokenRepository`) lo
  usan (ver Decisiones → Dominio). Tests primero: de los dos enums y uno por repositorio contra MySQL.
  Ejecutado en la base de tests dentro de una transacción deshecha, antes y después, con los repositorios y
  el manejador reales. En la base de este equipo, solo lectura: ningún tipo desconocido (0 de 2 roles; no
  hay tokens)
- Hecho el 2026-12-07: **los correos ya declaran UTF-8.** `SmtpMailer` no fijaba el juego de caracteres:
  PHPMailer declaraba `iso-8859-1` con los textos en UTF-8, y un cliente que respete lo declarado leía
  "RecuperaciÃ³n de contraseÃ±a". Los cuatro correos llevan tildes, "ñ" o "¿¡". Para poder probarlo, el
  armado del mensaje salió de `send()` a `message()` (ver Decisiones → Infraestructura), y `SmtpMailerTest`
  lo lee sin red, como un cliente: asunto y las dos partes del cuerpo, más STARTTLS, autenticación y
  remitente. Tests primero (fallaron los 3 de la codificación). **Falta mandar un correo real** y mirarlo en
  el buzón: el envío y la negociación STARTTLS solo se prueban así
- Hecho el 2026-12-07: `Router::resolve()` con una ruta sin barra (`''`, `auth`, `*`) lanzaba el aviso de PHP
  "Undefined array key 1" antes del 404. Ahora sin segundo segmento es un contexto desconocido (una línea,
  `?? ''`). Se quitó la marca de incompleto del test, que falló sin el arreglo. **Por HTTP no llegaba**,
  aunque estaba anotado como algo que provoca cualquier visitante: probado con peticiones en crudo a `php -S`
  arrancado como la app, un destino sin barra corta la conexión y `*` llega como `PATH_INFO = "/*"`; con
  Apache o Nginx se rechaza antes (no probado) y `OPTIONS *` lo corta CORS. Se arregló para que el router no
  dependa de eso. No se probó en una copia de la API
- Hecho el 2026-12-07: **un User-Agent largo o que no es UTF-8 ya no da 500.** `refresh_tokens.userAgent` es
  `VARCHAR(500)` en utf8mb4 y MySQL en modo estricto rechaza lo que no cabe (error 1406) o no es UTF-8 válido
  (1366, también una "ñ" en Latin-1), así que el login y el refresh daban 500. Solo con la contraseña correcta
  o una cookie válida: no lo provocaba un anónimo, pero sí cualquiera con su propia cuenta. Ahora `Request`
  lo limpia a la entrada (ver Decisiones → HTTP). Tests primero, en proceso y con servidor real. Probado en una
  copia de la API con su propia base y cuentas inventadas, antes y después: login con 501 caracteres o con un
  byte `\xFF`, de 500 a 200, y el refresh con el mismo navegador también 200; se guardan 500 caracteres y
  `Mozilla ? Firefox`; ningún 5xx en el log
- Hecho el 2026-12-07: **cerrar sesión con una cookie robada y ya renovada saca al ladrón.** `Logout` solo
  borraba esa fila: la sesión que el ladrón obtuvo al renovar seguía viva y ya nadie presentaba el token
  viejo. Ahora se trata como reutilización y cierra todas las sesiones del usuario (ver Decisiones →
  Autorización). Test primero. Probado en una copia de la API con su propia base `_wt_logout` y cuentas
  inventadas, antes y después: el ladrón renueva con la cookie del portátil y la dueña pulsa "Cerrar sesión"
  ahí; antes le quedaban 2 sesiones vivas y el ladrón seguía renovando (200); después 0 y el ladrón recibe
  401. Las sesiones de otra cuenta siguen y un logout normal no cambia. Ningún 500
- Hecho el 2026-12-07: **nadie puede quedarse con una cuenta registrando un email ajeno.** Quien registraba
  el email de otro con su propia contraseña se quedaba con la cuenta en cuanto el dueño del buzón hacía
  clic en el enlace de confirmación (el primero, o el de reenviar que trae el aviso de cuenta existente).
  Ahora confirmar pide también la contraseña de la cuenta, y cambiar la contraseña con el enlace de
  recuperación confirma la cuenta (ver Decisiones → Aplicación y → Frontend). Tests primero. Probado en una
  copia de la API con su propia base `_wt_confirm` y cuentas inventadas, antes y después: antes, el enlace
  confirmaba sin pedir nada y el atacante entraba con su contraseña; además, quien recuperaba la contraseña
  de una cuenta sin confirmar seguía sin poder entrar (`NOT_VERIFIED`). Después, sin contraseña da 400, con
  una que no es la de la cuenta 401 `BAD_CREDENTIALS` sin gastar el enlace, el atacante se queda en
  `NOT_VERIFIED`, el dueño recupera la contraseña y entra, y quien sí se registró confirma con la suya. La
  página nueva se probó en Node con un navegador de mentira (16 casos). **Falta recorrerla en el
  navegador**: registrarse, abrir el enlace, escribir una contraseña equivocada (aviso y se puede repetir) y
  después la buena
- Hecho el 2026-12-07: **dos renovaciones a la vez con el mismo token ya se detectan.** Las dos leían la
  sesión sin usar y renovaban, porque entre leerla y marcarla no había bloqueo; con un `logout-all`
  simultáneo, la sesión nueva sobrevivía. Ahora `Refresh` marca la sesión con `markAsRotated()`, que es
  atómico, y la petición que llega tarde se trata como reutilización (ver Decisiones → Aplicación y →
  Infraestructura). Tests primero; uno lanza un segundo proceso que tiene que esperar el bloqueo de la fila
  y recibir "no". Probado con una copia de la app en una carpeta temporal, su propia base `_wt_refresh` y
  `PHP_CLI_SERVER_WORKERS=4`, 40 rondas de dos renovaciones a la vez: antes, en 31 renovaron las dos y
  quedaron dos sesiones vivas; después, en las 40 renueva una, la otra recibe 401 y no queda ninguna
  sesión. Ningún 500. La base y la copia se borraron al terminar. No se probó un `logout-all` simultáneo
  por HTTP (lo cubren los tests)
- Hecho el 2026-12-07: **nadie puede inventar entradas en el log** (CWE-117). `HandlerExceptions` copiaba
  la ruta tal cual, y un `%0A` en la URL dejaba en el log líneas con la fecha y el formato que quisiera el
  visitante. Ahora cada entrada ocupa una sola línea, con los caracteres de control escapados en toda la
  entrada (ver Decisiones → Infraestructura). Tests primero (14 fallaron con el código anterior).
  Probado en una copia de la API, antes y después: `GET /auth/x%0A[fecha] [200][OK] …` dejaba dos líneas
  inventadas y ahora queda todo en la línea del 404, con `\n` visible; lo mismo con U+2028. No se provocó
  un 500 real para ver su traza en una línea (lo cubren los tests)
- Hecho el 2026-12-07: **una cookie mandada como lista ya no da 500.** Con `refreshTokenJKApp[]=x` (o
  `[a]=x`) PHP entrega un array, y `CookieManager::get()` lo devolvía a un `?string`: `TypeError` en refresh
  y en los dos logout. Ahora `get()` solo devuelve texto; lo demás cuenta como cookie ausente. Test primero
  (el de servidor real dejó de estar marcado como incompleto). Probado en una copia de la API, antes y
  después: con las dos formas de lista, refresh pasa de 500 a 401 `TOKEN_INVALID` y los dos logout de 500
  a 200, lo mismo que con una cookie desconocida; ninguna línea de 5xx en el log
- Hecho el 2026-12-07: **un cuerpo JSON que es un número, un texto o un booleano ya no da 500.**
  `json_decode()` los devuelve tal cual y `Request::create()` los pasaba a un parámetro `?array`: `TypeError`
  en cualquier ruta, también `/auth/me` y `refresh`, porque el contenedor crea la petición para todas.
  Ahora se tratan como el JSON inválido: el cuerpo queda en `null` (ver Decisiones → HTTP). Test primero:
  el de servidor real dejó de estar marcado como incompleto. Probado en una copia de la API, antes y
  después: login y register con cuerpo `5`, `"hola"` y `true` pasan de 500 a 400 `INCOMPLETE_PAYLOAD`;
  refresh y `/auth/me` sin credenciales, de 500 a 401 `TOKEN_INVALID`; ninguna línea de 5xx en el log
- Hecho el 2026-12-07: **un campo que no es texto ya no da 500.** Una lista o un objeto donde va un texto
  pasaba `PayloadValidator` (solo miraba presencia) y el DTO lanzaba `TypeError`: 500 `SERVER_ERROR` y una
  traza en el log, al alcance de cualquier visitante anónimo en los 8 controllers que leen el cuerpo. Ahora
  `PayloadValidator` exige texto y responde 400 `INVALID_INPUT` (ver Decisiones → HTTP), con los tests
  primero. Probado en una copia de la API, antes y después: login con `email` o `rawPassword` como lista u
  objeto, y register, request-new-password, resend-confirm-account, confirm, verify-reset-token y
  reset-password con todos los campos como lista: antes 500 (8 `TypeError` en el log), después 400 y
  ninguna línea de 5xx; un login normal con contraseña incorrecta sigue dando 401. El front solo manda
  texto (los `.value` de los formularios y el token de `location.hash`). No se recorrió en el navegador
- Hecho el 2026-12-07: **`UserRepository::save()` ya no pisa otra cuenta.** Hacía `INSERT … ON DUPLICATE
  KEY UPDATE`, que también salta con el email único: guardar una cuenta nueva con un email ya usado le
  dejaba a la cuenta existente el nombre, los apellidos, la contraseña y la confirmación de la nueva, sin
  ningún error. Solo lo deshacía la transacción del registro. Ahora el adaptador mira si el id existe y
  hace `UPDATE` por id o un `INSERT` normal (ver Decisiones → Infraestructura). Y el choque con el email
  que solo aparece al guardar (dos registros simultáneos, que antes daban un 500) sale como
  `EmailAlreadyExistsException`: el registro público responde su 201 y avisa a la cuenta, y el alta por
  admin y el CLI dan su 409. Test primero, en el contrato: falló en el adaptador y en el fake, y pasa
  con el arreglo. Ejecutado con los adaptadores de MySQL sobre la base de tests: alta, confirmar, login
  con rehash (bcrypt → Argon2id) y cambiar contraseña guardan bien, y un segundo registro que no ve la
  cuenta (carrera simulada) termina sin error, con el aviso a la cuenta existente y la cuenta intacta. No se
  probó por HTTP contra la API ni con dos peticiones simultáneas de verdad
- Hecho el 2026-12-07: `ResendConfirmationAccountToken` era el único caso de uso que llamaba a `begin()`
  **dentro** del `try`. Si la transacción no se podía abrir, el `catch` pedía un rollback que también
  fallaba ("There is no active transaction") y ese segundo error tapaba al primero en el log; el
  cliente recibía un 500 igual. Ahora `begin()` va antes del `try`, con el test primero (ver Decisiones
  → Aplicación). Ejecutado: el `rollback()` del adaptador real sin transacción lanza esa excepción; con
  un gestor de transacciones que falla al abrir, antes salía el error del rollback y ahora el original.
  Los otros ocho ya lo tenían fuera (leído en el código; ejecutado solo en `PasswordRecovery`), pero
  ningún test lo fija en ellos

- Hecho el 2026-12-07 (rama `seguridad/token-fuera-de-la-url`): **los tokens de confirmación y de
  recuperación ya no viajan en la URL**, que el servidor web escribe en su registro de accesos. Van en el
  cuerpo de un POST y el enlace del correo los lleva tras `#` (ver Decisiones → HTTP y → Frontend).
  Probado en una copia de la API, antes y después: los GET con el token dan 404, confirmar, verificar y
  cambiar la contraseña funcionan por POST, el login entra con la contraseña nueva y el registro de
  `php -S` ya no contiene ningún token. El front se probó en Node con un DOM simulado. **Falta recorrerlo
  en el navegador**: registrarse, abrir el enlace (la barra debe quedar sin `#confirmation=…`), recuperar
  la contraseña y entrar con la nueva; en la pestaña Red, POST sin el token en la URL. Tampoco se probó un
  correo real

- Hecho el 2026-12-07: **`bin/cli.php` recortaba la contraseña** que se teclea en `create-admin`
  (`trim()` al leerla y otra vez al armar el DTO). Ni el front ni el backend la recortan, así que una
  contraseña que empezara o acabara en espacio se guardaba sin ellos y el admin recibía
  `BAD_CREDENTIALS` al entrar con lo que tecleó. Ahora solo se le quita el salto de línea (ver
  Decisiones → Infraestructura). El CLI no tiene tests, así que se probó ejecutando el `create-admin`
  real con `abcdef` más dos espacios y un email ya registrado, para que se detuviera antes de escribir:
  antes del cambio salía "contraseña de menos de 8 caracteres" y después "email ya registrado", con
  las tablas iguales. Deshacer cualquiera de las dos mitades del cambio devuelve el fallo. No se probó
  un alta completa ni el login posterior con una contraseña con espacios

- Hecho el 2026-12-07: **si el admin pedía `user_role`, el rol base se asignaba dos veces** a la cuenta
  nueva (una en `CreateUserService`, otra en `RegisterUserWithRole`). `user_roles` tiene clave primaria
  `(roleId, userId)` y PDO lanza excepciones, así que el segundo `INSERT` fallaría, la transacción se
  desharía y saldría un 500: un admin no podría crear un usuario normal. Ahora el caso de uso pregunta
  con `hasRole()` antes de asignar, con el test primero (ver Decisiones → Aplicación). Para que el test
  pudiera fallar, el fake pasó a rechazar la pareja repetida, como la base. Ejecutado en memoria: antes
  se pedía dos veces la misma pareja y ahora una. Leídos de la base real, solo lectura: la clave primaria,
  el modo de errores y que el `hasRole()` del adaptador real responde bien. **No ejecutado contra MySQL
  el alta completa** (sería escribir en la base): falta crear un usuario con `user_role` desde una sesión
  de admin. El front todavía no llama a `/auth/create-user`

- Hecho el 2026-12-07 (rama `seguridad/registro-no-revela-email`): **el registro público responde el mismo
  201 exista o no la cuenta**, y a la cuenta existente le llega un correo de aviso (ver Decisiones →
  Aplicación). Probado en una copia de la API: antes, el segundo registro del mismo email daba 409;
  después, las dos respuestas son idénticas byte a byte y el segundo no crea ninguna fila; nombre o
  contraseña inválidos dan el mismo 400 en los dos casos; el `create-admin` real sigue rechazando el email
  repetido. **No cierra la fuga del todo**: registrarse y después intentar entrar, y el tiempo de
  respuesta, todavía la delatan (ver hallazgos del lote). No se probó un correo real

- Hecho el 2026-12-07: `LogoutAll` no era idempotente, aunque la línea "Logout / LogoutAll (idempotente,
  por cookie)" de arriba lo decía: sin cookie, o con una sesión que ya no existe, lanzaba `TOKEN_INVALID`
  y no borraba la cookie. Ahora responde éxito en los dos casos, con el test primero (ver Decisiones →
  Autorización). Probado en una copia de la API: sin cookie y con una cookie desconocida da 200, la
  segunda con la cabecera que borra la cookie, y la sesión guardada en la base sigue ahí. No se probó
  cerrar sesiones de verdad por HTTP (haría falta la cookie del usuario). El front todavía no llama a
  `/auth/logout-all-sessions`

- Hecho el 2026-12-07 (rama `seguridad/refresh-detecta-reutilizacion`): **la rotación detecta la
  reutilización**. El token usado se queda guardado y marcado, y si vuelve a presentarse se cierran todas
  las sesiones del usuario (estricto, sin margen; ver Decisiones → Aplicación). Probado en una copia de la
  API, antes y después: antes, quien volvía con el token viejo recibía 401 y el que tenía el nuevo seguía
  dentro; después, volver con el viejo deja cero sesiones, también en el otro navegador. Con dos
  renovaciones a la vez apareció un deadlock (un 500 en 1 de cada 3 rondas), arreglado: 0 de 40; ningún
  test lo fija. Migración `006` aplicada en la base de este equipo, comprobado después en una copia de la
  API (login con contraseña incorrecta, refresh y logout-all con cookies desconocidas, sin ningún 500). No
  se probó un login correcto ni una renovación real (harían falta la contraseña o la cookie del usuario)

- Hecho el 2026-12-07: `Login` comprobaba la confirmación de la cuenta antes que la contraseña, así que
  quien solo conocía un email podía saber, sin la contraseña, que la cuenta existía y estaba sin confirmar.
  Ahora la contraseña va primero, con el test primero (ver Decisiones → Manejo de errores). Probado en una
  copia de la API: contraseña incorrecta y email inexistente siguen dando el mismo 401 `BAD_CREDENTIALS`.
  El caso "sin confirmar" solo lo cubren los tests: la base de este equipo no tiene cuentas sin confirmar

- Hecho el 2026-12-07: `RawPassword::create()` medía bytes y dejaba pasar contraseñas de 4 caracteres con
  "ñ" o tildes, o de 2 emojis. Corregido con el test primero (ver Decisiones → Dominio). Probado también
  por el registro real en una copia de la API: 400 `INVALID_INPUT` y ningún usuario creado
- Hecho el 2026-12-07: un hash guardado roto (`"abc"`, un MD5, la contraseña en texto plano) pasaba por
  contraseña incorrecta (`BAD_CREDENTIALS`). Ahora `PasswordHash::verify()` lo trata como dato corrupto
  (500), con el test primero (ver Decisiones → Dominio). Probado: el adaptador real con un hash roto sale
  como 500 `CORRUPTED_DATA` por el manejador real, y el hash Argon2id del usuario real sigue pasando (login
  con contraseña incorrecta en una copia de la API: 401). No se probó un login con un hash roto en la base
- Hecho el 2026-12-07: `RoleId::equals()` pedía un `UserId` (comparar dos `RoleId` daba `TypeError`).
  Ahora pide un `RoleId`, con el test primero. Se eligió frente a borrarlo, aunque nadie lo llama, para que
  todos los ids tengan `equals()`. Sin camino real que probar: no tiene llamadores
- Hecho el 2026-12-07: `UUIDv7::fromString()` aceptaba cualquier UUID (`Uuid::isValid()`): otra
  versión, el nulo, entre llaves (se guardaba con las llaves) o en mayúsculas (y `equals()` no lo igualaba
  al mismo id en minúsculas). Ahora exige el formato exacto de `generate()`, con el test primero (ver
  Decisiones → Dominio). Antes se comprobó que los 9 ids guardados en la base de este equipo lo cumplen, y
  después se cargaron con los repositorios reales el usuario, sus 2 roles y los 2 roles del sistema, y se
  probó un login con contraseña incorrecta en una copia de la API (401). Los `refresh_tokens` no se
  cargaron por su repositorio (pide el valor del token); sus ids se revisaron con la consulta de Comandos

- Hecho el 2026-12-07: `UserName` y `LastName` medían bytes y aceptaban nombres de solo espacios.
  Corregidos con el test primero (ver Decisiones → Dominio)
- Hecho el 2026-12-07: `UserName::fromString()`, `LastName::fromString()` y `Email::fromString()` para
  los valores guardados. `UserRepository::reconstitute()` ya no usa la regla del cliente en ningún campo
  (ver Decisiones → Dominio)
- Hecho el 2026-12-07: **el log podía copiar datos personales por la traza.** `HandlerExceptions` registra
  la excepción previa entera, traza incluida, y con los valores de `php.ini-development` PHP pone en la
  traza los argumentos de cada función (hasta 15 caracteres de cada texto). Ahora los dos bootstraps fijan
  esos ajustes (ver Decisiones → Infraestructura). Comprobado con el `public/index.php` y el `bin/cli.php`
  reales arrancados con los valores de desarrollo: antes del cambio un nombre inventado llegaba al log,
  después no. No se probó con datos corruptos reales en la base
- Hecho el 2026-12-07: `phpmailer/phpmailer` 7.1.1 → 7.5.0 por 8 avisos de seguridad (inyección de
  cabeceras y de direcciones, ReDoS, lectura de datos tras el TLS). Solo cambió `composer.lock`; `composer
  audit` queda limpio. Las 18 piezas de PHPMailer que usa `SmtpMailer` son idénticas en las dos versiones
  y el mensaje que arma es el mismo (comprobado sin red, con `preSend()`). Falta enviar un correo real:
  la negociación STARTTLS con el servidor SMTP solo se prueba así

**Orden propuesto el 2026-12-04 (sin aprobar todavía por el usuario):** pendientes del guard (cerrados el
2026-12-05) → terminar la vista de perfil (escrita el 2026-12-05) → tests automatizados (casos de uso, repositorios y capa HTTP, el 2026-12-07) → Training.

**Bounded context Training — DIEZ ENTREGAS ESCRITAS (2026-12-07, 2026-12-11 y 2026-12-12) Y LA 11a (2026-12-14), falta la revisión del usuario.**
Rutinas de ejercicio con ejercicios propios de cada usuario. Las decisiones están en Decisiones → Training.
Entregas: 1) "Mis ejercicios", backend y front; 2) rutinas, backend; 3) páginas de rutinas; 4) entrenar una
rutina (cronómetro, series marcadas y duración guardada); 5) ejercicios unilaterales; 6) guardar las series hechas
y sus repeticiones; 7) el peso real de cada serie; 8) estadísticas y rachas; 9) progreso por
ejercicio; 10) gráficas en SVG.

- **Entrega 1 escrita (2026-12-07), falta la revisión del usuario.** CRUD de "Mis ejercicios": dominio,
  cuatro casos de uso, `ExerciseRepository`, migración `009`, cuatro rutas protegidas, la página
  `frontend/Training/Exercises/` y el enlace "Mis ejercicios" en `jk-navigation`. Tests primero en cada pieza,
  con mutaciones. Las que sobreviven son equivalentes; tres de ellas por cómo se escribió el mutante. Probado
  en una copia de la API (puerto 8001, base `_wt_training`, dos usuarios inventados y confirmados con SQL,
  sin correos): CRUD completo; el otro usuario recibe 404 al editar o borrar y no ve los ejercicios ajenos;
  nombre repetido en mayúsculas 409, y el mismo nombre en otro usuario 201; enlace `http:` o `javascript:`,
  campos como lista u objeto y cuerpo `5` dan 400; id mal escrito o inexistente 404; sin token 401. Ningún
  500 de Training. La página se probó en Node con un navegador de mentira (34 casos y 8 roturas detectadas).
  **Falta**: aplicar la `009` en la base de este equipo y recorrer la página en el navegador con una cuenta
  de verdad
- Hecho el 2026-12-07 (visto en esa prueba, venía de Auth): **un access token cuyo JSON no vale ya no da
  500.** Con `Bearer abc.def.ghi`, una cabecera o un cuerpo que no son JSON, JSON demasiado anidado o UTF-8
  inválido, cualquier ruta protegida (`/auth/me` incluida) daba 500 `BAD_CONFIGURATION` y una traza en el
  log: Firebase lanza `DomainException` también para "llave inválida o corta", y `JWTVerify` traducía toda
  `DomainException` a configuración. Ahora la llave se comprueba al construir y esa excepción sale como 401
  `TOKEN_INVALID` (ver Decisiones → Infraestructura). Tests primero (los 3 incompletos y 5 casos nuevos
  fallaron); 7 mutaciones detectadas. Probado en una copia de la API con llaves nuevas y su propia base,
  antes y después: los tres tokens rotos pasan de 500 a 401 y de 6 líneas 5xx a 0 en el log, un token
  válido sigue dando 200 en `/auth/me` y en `/training/exercises`, y con una llave de 1024 bits la respuesta
  es 500 `BAD_CONFIGURATION` con los bits en el log
- **Entrega 2 escrita (2026-12-07, rama `feat/training-rutinas`), falta la revisión del usuario.** Rutinas en
  el backend: agregado `Routine` con sus entradas (1 a 30), cuatro casos de uso más `RoutineEntriesOfOwner`,
  `RoutineRepository`, migración `010`, cuatro rutas protegidas, y `DeleteExercise` que responde 409
  `EXERCISE_IN_USE` con los nombres de las rutinas. Tests primero en cada pieza, con mutaciones: las que
  sobreviven son equivalentes (el filtro por dueño de la consulta de entradas, que ya llegan filtradas por
  rutina, y la salida temprana de `ListRoutines` con la lista vacía). Probado en una copia de la API (puerto
  8001, base `_wt_training`, dos usuarios inventados y confirmados con SQL, sin correos): CRUD completo;
  nombre repetido 409, y el mismo nombre en otro usuario 201; un ejercicio ajeno, inexistente o mal escrito,
  0 o 31 entradas, mínimo > máximo, 3 decimales, números como texto, entradas como objeto o una entrada que
  es texto dan 400; sin `entries`, `INCOMPLETE_PAYLOAD`; la rutina de otro usuario 404; borrar un ejercicio en
  uso 409 con `["Pierna","Torso pesado"]`; MySQL no deja borrar la cuenta con rutinas (1451). Ningún 5xx en
  el log y ningún nombre de rutina en él
- **Entrega 3 escrita (2026-12-07), falta la revisión del usuario.** La página `frontend/Training/Routines/`
  (lista + formulario con filas de entradas, ↑/↓, quitar), "Mis rutinas" en `jk-navigation` y el aviso de
  `EXERCISE_IN_USE` con los nombres en "Mis ejercicios". Probada en Node con el navegador de mentira
  (`tests/frontend/routines.test.mjs`, 41 comprobaciones) y 22 mutaciones, todas detectadas tras cerrar un
  hueco. **Falta**: aplicar la `009` y la `010` en la base de este equipo y recorrer las dos páginas en el
  navegador con una cuenta de verdad
- **Entrega 4 escrita (2026-12-07, en `main` sin commit), falta la revisión del usuario.** Entrenar una
  rutina: agregado `Workout` (sesión) con `WorkoutPeriod`, casos de uso `RecordWorkout` y `ListWorkouts`,
  `WorkoutRepository`, migración `011`, `GET /training/workouts` y `POST /training/workouts/create`, la página
  `frontend/Training/Workout/` (cronómetro de descanso, duración de la rutina, una casilla por serie, últimas
  sesiones) y el botón "Entrenar" en cada tarjeta de "Mis rutinas". Tests primero en cada pieza, con
  mutaciones: en el backend 37, todas detectadas tras quitar dos redundancias de `WorkoutPeriod` (una
  expresión regular que ya cubría la vuelta de la fecha; el `!` de `createFromFormat` se deja, equivalente en
  PHP 8.3); en el front 33, todas detectadas tras cerrar un hueco (descartar no comprobaba que se suelta la
  pantalla). Probado en una copia de la API (puerto 8001, base `_wt_training`, dos usuarios inventados, sin
  correos): guardar y listar (la más reciente primero); sin token 401; la rutina de otro, una que no existe o
  un id mal escrito 404; fin antes del inicio, más de 6 h, fin en el futuro, inicio de hace 31 días, año 1900,
  fecha sin `Z`, 30 de febrero y una fecha como número 400; sin un campo `INCOMPLETE_PAYLOAD`; otro usuario no
  ve las sesiones ajenas; borrar la rutina deja la sesión con `routineId` nulo y su nombre. Ningún 5xx ni
  nombres de rutina en el log. La página se probó en Node con un navegador de mentira y un reloj falso
  (`tests/frontend/workout.test.mjs`, 67 comprobaciones desde el 2026-12-08). **Falta**: aplicar la `011` y recorrer la página
  en el móvil y en el ordenador (vista dividida, cronómetro fijo arriba al bajar, pantalla que no se apaga)
- **Entrega 5 escrita (2026-12-11, commit `44ece94` del usuario), falta recorrerla en el navegador.** Ejercicios
  unilaterales (ver Decisiones → Training): `Exercise` con `unilateral`, migración `012`,
  `PayloadValidator::validateBool()`, el campo en el alta, el cambio, el listado de ejercicios y el ejercicio de
  cada entrada de `GET /training/routines`; en el front, la casilla y la etiqueta en "Mis ejercicios", el aviso
  "× 2 lados = N" y "por lado" en "Mis rutinas", y las casillas izquierda/derecha al entrenar. Tests primero en
  cada pieza; mutaciones: 19 en el backend y 21 en el front, todas detectadas. Probado en una copia de la API
  (puerto 8001, base `_wt_unilateral` con 001-012, llaves nuevas, SMTP de relleno, dos usuarios inventados y
  confirmados con SQL; la base y la copia se borraron al terminar): crear unilateral y bilateral; sin el campo o
  en `null` 400 `INCOMPLETE_PAYLOAD`; `"true"`, `1`, `0` o una lista 400 `INVALID_INPUT`; editar en los dos
  sentidos; el ejercicio de otro usuario 404; la rutina guarda 4 series y su listado trae `unilateral`, que
  cambia al editar el ejercicio. Ningún 5xx tras arrancar. **Falta**: aplicar la `012` (y antes 009-011) y
  recorrer las tres páginas en el navegador con una cuenta de verdad
- **Entrega 6 escrita (2026-12-12, commit `2301e25` del usuario), falta recorrerla en el navegador.** Guardar las series hechas
  y sus repeticiones (ver Decisiones → Training → "Qué se guarda"): en el dominio `RepCount`, el enum `Side`,
  `CompletedSet`, `MarkedSet`, `WorkoutEntry` y `Workout` con sus entradas; `RecordWorkout` carga también los
  ejercicios de la rutina; migración `013`; `CompletedSetsJson` y `completedSets` obligatorio en
  `POST /training/workouts/create`; las entradas en la respuesta y en `GET /training/workouts`. En el front, un campo
  de repeticiones junto a cada casilla, `completedSets` al guardar y el historial plegable. Tests primero en cada
  pieza; mutaciones: 46 en el backend y 32 en el front. Las que sobrevivieron al principio destaparon tests débiles
  (dos casillas que fallaban por el lado y no por lo que querían probar, y dos comprobaciones que faltaban en el
  front) y se arreglaron. Queda una equivalente: quitar el `ORDER BY` de las entradas, porque InnoDB ya las da en el
  orden de la clave primaria; se deja porque SQL no lo garantiza. Probado en una copia de la API (puerto 8001, base
  `_wt_workout_sets` con 001-013, llaves nuevas, SMTP de relleno, dos usuarios inventados y confirmados con SQL; la
  base y la copia se borraron al terminar), 31 casos:
  - guardar con series y repeticiones (unilateral y bilateral) da 201 y la respuesta y el listado traen las
    entradas copiadas con las series ordenadas; sin casillas, 201 con las entradas y ninguna serie;
  - dan 400 `INVALID_INPUT`: lado en un bilateral, sin lado en un unilateral, entrada 2 o -1, serie 3, otro
    ejercicio en esa entrada, id mal escrito, casilla repetida, reps 0, 101, `"10"` o 10.5, lado `"both"`, `entry`
    como texto, una casilla que es un texto y `completedSets` como objeto; sin `completedSets`, 400
    `INCOMPLETE_PAYLOAD`; ninguno guarda nada;
  - cambiar después el ejercicio (nombre y a bilateral) y la rutina no cambia la sesión guardada; una pestaña con
    la rutina vieja da 400 y con la nueva 201;
  - otro usuario no ve las sesiones y con la rutina ajena recibe 404; borrar la rutina y el ejercicio deja la
    sesión sin rutina y la entrada sin ejercicio, con sus nombres y series.

  Ningún 5xx, y ningún nombre ni email en el log. La página se probó en Node (`workout.test.mjs`, 109
  comprobaciones). **Falta**: aplicar la `013` (y antes 009-012) y recorrer la página en el móvil: marcar, escribir
  repeticiones, recargar, una repetición inválida (en rojo y no deja terminar), terminar y desplegar el historial
- **Entrega 7 escrita (2026-12-12, commit `e02bf92` del usuario), falta recorrerla en el navegador.** El peso que se levantó de
  verdad en cada serie (ver Decisiones → Training → "Peso real por serie"): `CompletedSet` lleva un `?Weight` (el
  mismo value object y la misma regla que el peso de una rutina), `weightKg` en cada casilla de `completedSets` y en
  las series de la respuesta y del listado, migración `014`. En el front, un campo de kg junto a las repeticiones que
  sale prellenado al marcar la serie, y el peso en el historial. Tests primero en cada pieza; mutaciones: 13 en el
  backend y 25 en el front, todas detectadas. Una que sobrevivía (`\d{1,5}` en vez de `\d{1,4}` en la forma del peso)
  era equivalente porque el rango ya limita la magnitud: se quitó el límite redundante de la expresión. Dos que
  aceptaban `.5` y `12.` se cerraron con dos casos más en el test (un `type="number"` no las entrega, pero la regla
  escrita las rechaza). Probado en una copia de la API (puerto 8001, base `_wt_workout_weight` con 001-014, llaves
  nuevas, SMTP de relleno, dos usuarios inventados y confirmados con SQL; la base y la copia se borraron al
  terminar), 18 casos: guardar con pesos distintos al de la rutina, enteros, con decimales, `null` y ausente (201, y
  la respuesta y el listado traen cada uno; el peso planeado de la entrada no cambia); 0,01 y 1000 kg valen; 0, -5,
  1000,01, 12,125, `1e300`, `"12.5"`, `true`, una lista y un objeto dan 400 `INVALID_INPUT` sin guardar nada; editar
  después el peso de la rutina no cambia la sesión guardada; otro usuario no ve nada. En la base, `12.50`, `0.01`,
  `1000.00` y `NULL`. Ningún 5xx, y ningún nombre ni email en el log. La página se probó en Node
  (`workout.test.mjs`, 149 comprobaciones). **Falta**: aplicar la `014` (y antes 009-013) y recorrer la página en el
  móvil: marcar una serie (sale con el peso de la rutina), cambiar el peso y marcar la siguiente (sale con el nuevo),
  un peso inválido (en rojo y no deja terminar), terminar y desplegar el historial
- **Entrega 8 escrita (2026-12-12, commit `edaaf2c` del usuario), falta recorrerla en el navegador.** Estadísticas y rachas (ver
  Decisiones → Training → "Estadísticas y rachas"): en el dominio `UserTimeZone` (la zona IANA que manda el navegador y
  el número de semana de lunes a domingo en esa zona), `WeeklyStreak` (racha actual y mejor), `TrainingStats` (el
  resumen) y `WorkoutEntry::plannedSets()`; el caso de uso `GetTrainingStats`; `allByOwner()` en el puerto de sesiones
  (fake y MySQL, con contrato); `GET /training/stats?timeZone=…`; la página `frontend/Training/Stats/` y "Estadísticas"
  en `jk-navigation`. Sin migración. `Request::query()` pasa a declarar `array<string,mixed>` (lo que de verdad da
  `$_GET`). Tests primero en cada pieza; mutaciones: 50 en el backend y 35 en el front. Las que sobrevivieron:
  - destaparon un caso sin decidir (una sesión que por el margen de 5 minutos ya cae en la semana siguiente: ahora
    cuenta como de esta, igual que en la racha), un caso de uso que habría servido con las 50 últimas sesiones (test con
    51), y en el front la sesión sin comprobar, el redondeo de los minutos y un total que no es número (tests nuevos);
  - una equivalente se simplificó: el día local se calcula con el desfase (`getTimestamp() + getOffset()`) en vez de
    volver a leer la fecha; y el front decide la vuelta a UTC solo por el `code`, sin mirar el 400;
  - quedan tres equivalentes: `in_array` sin modo estricto (ningún nombre de zona es numérico), `$previous !== null`
    en `WeeklyStreak` (sin semanas la racha ya es 0) y `status !== 200` en el front (el servidor no manda `stats` con
    un error).

  Probado en una copia de la API (puerto 8001, base `_wt_stats` con 001-014, llaves nuevas, SMTP de relleno, dos
  usuarios inventados y confirmados con SQL; la base y la copia se borraron al terminar), 16 casos: una sesión guardada
  por la API y seis metidas con SQL (más viejas que los 30 días que deja la API) dan en `America/Mexico_City` esta
  semana 1, media 0,5, racha 3 y mejor 4, 3 de 10 series y la duración media esperada; en `UTC` la del domingo a las
  23:30 de México pasa a esta semana (2) y rompe la racha (1); otro usuario ve todo a cero y la duración en `null`;
  sin token 401; sin la zona 400 `INCOMPLETE_PAYLOAD`; vacía, inexistente, en minúsculas, `+05:00`, como lista, con salto
  de línea y `Asia/Calcutta` 400 `INVALID_INPUT`; por POST 404. Ningún 5xx, y ningún nombre ni email en el log. La página
  se probó en Node (`stats.test.mjs`, 40 comprobaciones). **Falta**: recorrer la página en el móvil y en el ordenador
  con una cuenta de verdad (las migraciones 009-014 ya están en la base de este equipo, desde el 2026-12-14)
- **Entrega 9 escrita (2026-12-12, PRs #17 y #16, fusionados), falta recorrerla en el navegador.** Progreso por ejercicio
  (ver Decisiones → Training → "Progreso por ejercicio y gráficas"):
  - **backend (#17)**: en el dominio `ExerciseProgress`, `ExerciseProgressGroup` y `ExerciseProgressPoint`; el caso de uso
    `GetExerciseProgress` (con `allByOwner()`, sin transacción) y sus DTO; `GET /training/exercise-progress`. Tests
    primero; 31 mutaciones: tres destaparon tests débiles (desempate por id de sesión, prefijos `id:`/`name:` de la
    clave del grupo, desempate final por clave) y se cerraron; quedan dos equivalentes (`>` → `>=` en el peso máximo, y
    "los que tienen id antes", que ya da la clave porque `id:` < `name:`, dejado explícito). Probado en una copia de la
    API (puerto 8011, base `_wt_progress` con 001-014; la base y la copia se borraron): el ejercicio renombrado sale con
    su nombre nuevo, el borrado agrupado por nombre con `exerciseId: null`, un ejercicio repetido en la rutina da un solo
    punto, los volúmenes con decimales cuadran, otro usuario recibe `[]`, sin token 401, por POST 404; ningún 5xx;
  - **tabla (#16)**: `frontend/Training/Stats/progress.js` (`loadProgress()`), una sección "Progreso por ejercicio" con
    un `<details>` por ejercicio y su tabla; `stats.js` pide estadísticas y progreso a la vez (`Promise.all`, cada uno
    avisa de su propio fallo). 51 mutaciones; tres sobrevivieron: dos equivalentes que se simplificaron y una
    (`exerciseId === null` → `!exerciseId`) que se cerró con un test.
- **Entrega 10 escrita (2026-12-12, PR #15 fusionado, más la conexión en `main` sin commit), falta verla en el
  navegador.** `frontend/Training/Stats/chart.js` (`lineChart({title, unit, points})`, SVG con `createElementNS`, sin
  librerías) y `chart.css`; después, en `main`, cada `<details>` del progreso lleva la gráfica antes de la tabla y
  `stats.html` enlaza `chart.css`. 38 mutaciones en la gráfica y 8 en la conexión, todas detectadas; la revisión de
  código de la gráfica encontró cuatro fallos que se arreglaron con test primero (una fecha sola `AAAA-MM-DD` salía un día
  antes al oeste de UTC, puntos en el mismo instante, el año cuando los puntos cruzan de año, y la línea del mismo color
  que el fondo). Tests en Node: `chart.test.mjs` 63 comprobaciones, `progress.test.mjs` 73, `stats.test.mjs` 42. Con las
  tres partes juntas en `main`: `composer test` 1625 tests, `composer test-frontend` y PHPStan en verde. **Falta**: ver
  la página en el móvil y en el ordenador (SVG, tooltips, CSS y lector de pantalla no se han probado en un navegador)
- Hecho el 2026-12-12: **el log ya no recibe un aviso por cada petición autenticada.** `JWTVerify::verify()` leía `iat` y
  `JWTGenerate` no lo ponía en el token, así que cada una dejaba `PHP Warning: Undefined property: stdClass::$iat` (no
  cambiaba ninguna respuesta; lo vio el agente del backend del progreso). Ahora el token lleva `iat` y el puerto devuelve
  solo `sub` (ver Decisiones → Infraestructura). Tests primero: `JWTGenerateTest` (nuevo; `JWTGenerate` no tenía) y tres
  casos en `JWTVerifyTest` (sin `iat` vale y sin aviso, con `iat` en el futuro 401); 8 mutaciones, todas detectadas.
  Worktrees de los agentes borrados (también sus ramas locales; las del remoto siguen). Probado en una copia de la API
  (puerto 8021, base `_wt_iat`, llaves nuevas, usuarios inventados; la base y la copia se borraron): el token del login
  trae `sub`, `iat` y `exp` (15 min); `/auth/me`, `/training/stats`, `/training/exercise-progress` y
  `/training/exercises` dan 200; un token sin `iat` (como los de antes) 200; uno con `iat` en el futuro 401
  `TOKEN_INVALID`; el log sin ningún aviso, 5xx, nombre ni email
- **Entrega 11a escrita (2026-12-14, en `main` sin commit), falta la revisión del usuario.** Guardar la sesión en curso en
  el servidor para retomarla en otro dispositivo, hasta pulsar "Terminar rutina" (ver Decisiones → Training → "Sesión en
  curso compartida"). Esta entrega es el backend y un cambio mínimo en el front; **la página todavía no sube ni recoge la
  sesión en curso** (eso es la 11b). Backend: en el dominio el agregado `WorkoutInProgress`, `WorkoutStart` (las reglas
  del inicio, con las de `WorkoutPeriod` hechas públicas), `WorkoutId::isWellFormed()` y dos excepciones; el puerto
  `WorkoutInProgressRepositoryInterface` (fake y MySQL, con contrato); `WorkoutRepositoryInterface::findByIdAndOwner()` y
  `save()`, que con un id repetido lanza `InvalidInputException`; los casos de uso `SaveWorkoutInProgress`,
  `GetWorkoutInProgress` y `DiscardWorkoutInProgress`, y `RecordWorkout`, que recibe el id y la versión, es idempotente y
  borra la sesión en curso; el servicio `MarkedSetsFromRequest` (sale de `RecordWorkout`); migración `015`; tres rutas
  nuevas y `id` obligatorio en `POST /training/workouts/create`. Front: `frontend/shared/uuidv7.js`, y la página de
  entrenar crea el id al pulsar "Iniciar rutina" (una sesión empezada sin id recibe uno al cargar) y lo manda al terminar,
  con `version: null`; así "Guardar de nuevo" tras perder la respuesta ya no duplica la sesión. Tests primero en cada
  pieza; mutaciones: 52 en el backend y 14 en el front. Cuatro sobrevivieron al principio y se cerraron:
  - el "ahora" en otra zona: el test usaba UTC+N fijo, que da igual; ahora cruza un cambio de horario (Madrid, de abril a
    marzo);
  - el `WHERE version` del `UPDATE`: el test pedía una versión nueva igual a la guardada, y MySQL no cuenta como cambiada
    una fila que no cambia;
  - un `ORDER BY` de las casillas que sobraba (la entidad ya las ordena): se quitó;
  - el GET con una sesión en curso no tenía test. El primero que se escribió esperaba `60.0` y JSON devuelve `60`:
    fallaba solo, y la mutación parecía detectada sin estarlo. Se cambió a 62,5.

  Probado en una copia de la API (puerto 8031, base `_wt_in_progress` con 001-015, llaves nuevas, SMTP de relleno, dos
  usuarias inventadas y confirmadas con SQL; la base y la copia se borraron al terminar), 44 casos con dos dispositivos de
  la misma usuaria:
  - el móvil sube la primera vez (versión 1) y el portátil la ve igual y la sigue (versión 2); el móvil con la versión
    vieja recibe 409 `WORKOUT_CONFLICT` sin pisar nada, y lo mismo al empezar otra mientras hay una;
  - dan 400 `INVALID_INPUT` sin cambiar nada: la misma sesión con otra rutina, un id que no es v7 o es v4, versión 0 o
    como texto, inicio en el futuro, de hace 31 días o sin `Z`, una casilla repetida, la entrada 30, reps 0 y
    `completedSets` como objeto; una rutina mal escrita da 404 y sin campos, 400 `INCOMPLETE_PAYLOAD`;
  - la otra usuaria no la ve, con la rutina ajena recibe 404 y descartar el id ajeno no la toca;
  - terminar con la versión vieja da 409 y no guarda nada; con la buena, 201 con el mismo id y la sesión en curso
    desaparece; repetirlo da la misma respuesta y una sola sesión guardada; seguirla después da 409 `WORKOUT_FINISHED`
    y no la revive;
  - descartar es idempotente, y terminar la descartada desde el otro dispositivo da 409; borrar la rutina borra su
    sesión en curso; terminar sin `version` (lo que manda hoy el front) da 201.

  Ningún 5xx de Training, y ningún nombre ni email en el log (los dos 500 son del registro con el SMTP de relleno). La
  página se probó en Node (`workout.test.mjs`, 155 comprobaciones; `uuidv7.test.mjs`, 7). **Falta**: terminar una rutina
  en el navegador con una cuenta de verdad (la `015` ya está aplicada)
- **Entrega 11b escrita (2026-12-14, en `main` sin commit), falta recorrerla en el navegador.** La página de entrenar sube
  la sesión en curso a la cuenta y la recoge en otro dispositivo (ver Decisiones → Training → "Sesión en curso
  compartida"). Solo front: `workout.js`, un estado de la sincronización dentro del cronómetro y un aviso de la sesión en
  curso de otra rutina (con enlace a ella y "Descartar esa sesión"), y sus estilos. Tests primero:
  - `workout.test.mjs` pasa de 155 a 229 comprobaciones. El navegador de mentira tiene ahora un servidor falso de la sesión
    en curso, con las reglas de versión de la API, y temporizadores que el test ejecuta (`runTimers()`), más una respuesta
    que el test retiene para probar lo que pasa mientras va en camino;
  - mutaciones: 58 en la sincronización. Las 18 que sobrevivieron al principio pedían casos sin probar (cambios mientras
    sube, terminar o retomar otra mientras sube, un 400 que no se reintenta, sin red al abrir, un unilateral al retomar,
    marcas que ya no tienen casilla…) y se cerraron con tests. Una era equivalente y se quitó (`clearSession()` cancelaba
    una subida que, sin sesión en marcha, no hace nada);
  - al escribirlos aparecieron dos fallos: uno del código (pulsar "Terminar" mientras subía hacía que se descartara la
    versión nueva, y terminar recibía un 409) y uno del arnés (`toast.js` recuerda el id de su temporizador entre páginas y
    cancelaba el de otra; ahora los ids no se reinician).

  Probado también con la página de verdad (`workout.js` con un DOM de mentira, peticiones y temporizadores reales) contra
  una copia de la API (puerto 8032, base `_wt_in_progress` con 001-015, llaves nuevas, una cuenta inventada con dos
  access tokens; la base y la copia se borraron al terminar), como dos dispositivos que se turnan, 12 casos: el móvil
  inicia y marca (versión 1); el portátil la retoma con sus repeticiones y la sigue (2); el cambio del móvil choca, carga
  lo de la cuenta y avisa sin pisarla; el móvil vuelve a subir (3); el portátil ve esa serie al volver a la pestaña y
  termina (una sola sesión guardada, con el mismo id y las 4 series); el móvil, al volver, la borra y avisa. Ningún 5xx de
  Training ni datos personales en el log. **Falta**: recorrerla en el navegador, en el móvil y en el ordenador con tu
  cuenta (el estado bajo los botones, el aviso de otra rutina y el CSS no se han visto)
- **Entrega 11c escrita (2026-12-14, en `main` sin commit), falta verla en el navegador.** "Mis rutinas" pide la sesión en
  curso de la cuenta: si es de una rutina de la lista, un aviso arriba ("Tienes una sesión en curso de «Torso», empezada el
  7 dic, 16:50. Continuarla", con el nombre de ahora de la rutina y enlace a su página de entrenar) y su botón "Entrenar"
  pasa a "Continuar", destacado. Se vuelve a mirar cada vez que se recarga la lista (al guardar o borrar una rutina). Si la
  petición falla, no se avisa de nada: es un extra. Tests primero (`routines.test.mjs`, de 41 a 65 comprobaciones; el
  arnés contesta aparte la ruta de la sesión en curso, así los tests de antes no cambian); 15 mutaciones, y las dos
  equivalentes del principio (mirar el 200 y que la respuesta sea un objeto) se juntaron en una sola comprobación del
  `routineId`. Probado con la página de verdad contra una copia de la API (puerto 8032, base borrada al terminar): sin
  sesión en curso, con una de "Pierna" guardada por la API (aviso, "Continuarla" y "Continuar" solo en su tarjeta) y tras
  descartarla. **Falta**: verla en el navegador
- **Propuesto el 2026-12-12, sin aprobar todavía por el usuario**, para usar el historial: 1) el peso real por serie
  (hecho, entrega 7); 2) estadísticas y rachas calculadas en el backend (hechos: entrega 8, y el progreso por ejercicio y
  sus gráficas, entregas 9 y 10); 3) la regla de "doble
  progresión" en el dominio (todas las series en el máximo del rango → subir el peso); 4) sugerencias con una API de IA
  detrás de un puerto (`TrainingAdvisor`). **Aviso**: la 4 choca con "sin API externa" de Training (que se decidió para
  los catálogos de ejercicios); también pide consentimiento, no mandar datos personales y limitar cuántas peticiones
  se hacen (la app no limita peticiones). Datos que ayudarían y no se guardan: el esfuerzo de cada serie (RPE o RIR)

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

### Dominio
- `PasswordHashInterface` en `Auth/Domain/Service/` (invariante de dominio)
- El formato del hash lo comprueba el adaptador, no el value object: `PasswordHash::verify()` lanza
  `CorruptedPersistedDataException` si `password_get_info()` no reconoce lo guardado, y `Password` solo
  exige que no esté vacío. Así el dominio sigue sin saber qué algoritmo se usa. Acepta cualquier formato que
  PHP reconozca (bcrypt incluido), porque el login rehace los hashes viejos. Límite aceptado: solo mira el
  comienzo, así que un hash cortado que empieza bien sigue saliendo como `BAD_CREDENTIALS`. El mensaje no
  copia el valor, que podría ser una contraseña guardada en texto plano (decidido el 2026-12-07)
- `TokenGeneratorInterface` / `TokenValidatorInterface` en `Auth/Application/Security/` — JWT es infraestructura
- `RawPassword::create()` valida 8 caracteres contados con `mb_strlen`, no bytes (corregido el 2026-12-07);
  no recorta ni cambia nada de lo escrito. `fromString()` sin validación (login, no revelar política)
- `UserName` y `LastName` (misma regla): se recortan los espacios de los extremos y no se guardan; solo
  letras (incluidas áéíóú, ñ y ü) separadas por el espacio simple, así que tabuladores y saltos de línea no
  pasan; la expresión lleva `u` para leer UTF-8 y rechazar bytes inválidos; de 3 a 32 letras contadas con
  `mb_strlen`, no bytes (decidido el 2026-12-07)
- `UserName::fromString()`, `LastName::fromString()` y `Email::fromString()` son para lo guardado en la
  base: aplican la misma regla que `create()` (la llaman) y, si no se cumple, lanzan
  `CorruptedPersistedDataException` (500 + log) con la `InvalidInputException` como previa. Se eligió validar al leer, como `UserId` y
  `TokenExpiration`: el value object siempre garantiza su regla y un dato corrupto se detecta. Precio
  aceptado: si la regla se endurece, los usuarios con datos que ya no la cumplen reciben un 500 en cada
  carga hasta que se corrijan sus datos; antes de endurecerla hay que revisar la base. El mensaje no copia
  el valor, que es un dato personal (decidido el 2026-12-07)
- `UUIDv7::fromString()` acepta solo el formato exacto que produce `generate()`: versión 7, variante RFC,
  minúsculas y con guiones (expresión propia, terminada en `\z`). Lo demás es `CorruptedPersistedDataException`.
  Misma idea que los `fromString()` de los nombres: el value object garantiza su regla al leer, y un mismo
  id solo puede escribirse de una forma, así `equals()` es fiable. Precio: una base con ids de otro formato
  da 500; la consulta para revisarla está en Comandos (decidido el 2026-12-07)
- `RoleType::fromString()` y `TokenType::fromString()` son para lo guardado, como los `fromString()` de los
  value objects: un valor que el código no conoce es `CorruptedPersistedDataException` (500 `CORRUPTED_DATA`),
  sin tolerar mayúsculas ni espacios, y el mensaje no copia el valor. Los repositorios no usan el `from()`
  nativo, que lanza `ValueError` (500 `SERVER_ERROR`). Se eligió frente a traducirlo en cada repositorio para
  que la regla viva en un sitio. Precio: nada impide que un repositorio nuevo use `from()`; lo advierte el
  comentario del método (decidido el 2026-12-07)
- `RefreshToken` entidad separada de `VerificationToken` (ciclos de vida distintos); guarda userAgent e ip
- `RefreshToken` guarda `rotatedAt`: un token renueva una sola vez y, usado, se queda guardado y marcado
  hasta que caduca, en vez de borrarse. La marca la pone solo el repositorio (`markAsRotated()`, atómico);
  la entidad la lee y no la cambia: `rotatedAt` es `readonly` (decidido el 2026-12-07)
- `User::register()` recibe el `UserId` desde el Use Case (idempotencia)
- Domain events: `User` acumula en `$domainEvents[]`, el llamador hace `pullDomainEvents()`
- `VerificationToken::ensureTokenValid(TokenType)` — la entidad hace cumplir su invariante.
  **Orden: tipo antes que expiración**, porque `TOKEN_EXPIRED` es una fuga aceptada a propósito y
  solo tiene sentido revelarla si el token era del flujo correcto
- `RefreshToken` se validó inline (1 llamador, 1 chequeo): consolidar sin duplicación es ceremonia

### Aplicación
- DTOs: uno por caso de uso; sin DTO cuando recibe un solo parámetro
- **Los casos de uso no se componen entre sí.** Cada uno es dueño de su transacción y sus eventos.
  Para compartir lógica se extrae un colaborador (`CreateUserService`) que **no** abre transacción,
  **no** despacha eventos, y **devuelve** lo que creó
- `CreateUserService` **hashea la contraseña antes de mirar si el email existe**: es lo que más tarda
  (Argon2id), y si solo se hacía con un email libre el tiempo del registro decía si el email tenía cuenta.
  Precio: un email repetido también paga el hash, y en el alta por admin y el CLI, que sí responden 409,
  sobra (decidido el 2026-12-07)
- `SeedRoles` y `PurgeExpiredTokens` son casos de uso que solo llama el CLI, sin transacción: cada rol o
  borrado vale por sí solo y repetirlos completa lo que faltó. `SeedRoles` guarda los roles de
  `RoleType::cases()` que no están; los que están conservan su id. `PurgeExpiredTokens` borra las sesiones y
  los tokens de verificación caducados de todos los usuarios; las sesiones usadas y vigentes se quedan,
  porque delatan una reutilización (decidido el 2026-12-07)
- `CreateUserService` asigna siempre `RoleType::User` → invariante "todo usuario tiene rol base",
  imposible de saltarse desde cualquier punto de entrada
- **Asignar un rol que el usuario ya tiene es un error de quien llama**, no algo que el repositorio
  ignore: `user_roles` lo rechaza por su clave primaria. El que pueda repetir pregunta antes con
  `hasRole()`. `RegisterUserWithRole` lo hace para cualquier rol, sin tratar `user_role` como caso
  especial, a cambio de una consulta más por cuenta creada. Se descartó que el adaptador ignore la
  repetición: el cambio estaría en el SQL y todavía no hay tests contra MySQL. Precio: un caso de uso
  futuro que dé un rol a un usuario que ya existe tiene que preguntar también; si no, falla, y falla
  ya en sus tests porque el fake lo rechaza igual (decidido el 2026-12-07)
- Transacciones vía `TransactionManagerInterface`; eventos y cookies **después** del commit
  (son efectos irreversibles)
- `begin()` va **antes** del `try`, nunca dentro: si abrir la transacción falla no hay nada que
  deshacer, y el `rollback()` del `catch` lanzaría "There is no active transaction" (así responde PDO),
  tapando en el log la causa real (decidido el 2026-12-07)
- El repositorio reconstituye entidades; el Use Case nunca llama a `reconstitute()`
- **Un refresh token ya usado cierra todas las sesiones del usuario** (estricto, sin margen; OWASP). Se mira
  antes que la caducidad y se borra la cookie; la respuesta sigue siendo 401 `TOKEN_INVALID` y el detalle va
  al log por el mensaje de la excepción, sin el valor del token. Cada renovación marca la vieja, guarda la
  sesión nueva y borra las caducadas del usuario en la misma transacción. Marcar va primero y es atómico
  (`markAsRotated()` devuelve si lo consiguió): de dos peticiones a la vez con el mismo token solo una
  renueva, y la otra (o una cuya sesión cerró un `logout-all` mientras tanto) se trata como reutilización.
  La que no consigue marcar confirma la transacción sin haber escrito nada, en vez de un `rollback` dentro
  del `try` que, si fallara, llevaría a un segundo `rollback` en el `catch`. Si la cookie nueva falla después
  del commit se borran la vieja y la nueva, la vieja primero, para que el siguiente intento de ese navegador
  no cuente como reutilización. Precio aceptado: dos pestañas que renuevan a la vez con la misma cookie
  cierran la sesión en todos los navegadores; desde el candado entre pestañas del front (ver Frontend) solo
  pasa sin Web Locks o con peticiones que no salen del front (decidido el 2026-12-07)
- **Confirmar la cuenta pide el enlace y la contraseña de la cuenta.** El enlace prueba que se tiene el
  buzón; la contraseña la eligió quien se registró, que pudo ser otro con un email ajeno. `AccountConfirm`
  mira el token primero (sin enlace válido no se prueba ninguna contraseña) y después la contraseña, como el
  login (`RawPassword::fromString`, sin recortar); si no coincide, 401 `BAD_CREDENTIALS` y el enlace no se
  gasta. La salida del dueño que no conoce la contraseña es "recuperar contraseña": `ResetPassword` confirma
  la cuenta, porque ese enlace también llegó al buzón y la contraseña nueva la elige quien lo tiene. Se
  descartaron elegir la contraseña al confirmar en vez de al registrarse (cambia registro, CLI y alta por
  admin) y los parches sin tocar la confirmación (el primer correo seguía confirmando la contraseña del
  otro). Precio: un paso más al confirmar (decidido el 2026-12-07)
- **El registro público no dice si un email tiene cuenta.** `RegisterUser` atrapa
  `EmailAlreadyExistsException`, hace rollback, busca la cuenta y despacha
  `RegistrationAttemptedWithExistingEmail`, del que cuelga el correo `SendExistingAccountNotice` (con el
  nombre guardado, sin token, con enlaces a entrar, recuperar la contraseña y reenviar la confirmación); la
  respuesta es el 201 de siempre. El alta por admin y el CLI conservan el 409: ahí no hay fuga. La
  validación de los cuatro value objects va antes de `VerifyEmailExist` y no puede moverse, porque sería
  otra fuga (decidido el 2026-12-07)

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

Principios que sostienen esa tabla:
- **Dos audiencias**: el mensaje de la excepción se escribe para el log (detalle máximo, con
  `previous` encadenado); lo que ve el cliente lo decide el handler desde el mapa. En 5xx divergen siempre
- **Diseñar desde el catch**, no desde el throw: la pregunta no es "qué salió mal" sino "cuántas
  salidas distintas necesita el handler"
- **Lo que revela que una cuenta existe va después de la contraseña.** En `Login`: existe → contraseña →
  confirmada. Quien falla la contraseña recibe `BAD_CREDENTIALS`, igual que con un email inexistente, y
  solo quien la acierta ve `NOT_VERIFIED`, con su enlace para reenviar el correo (decidido el 2026-12-07)
- **Clasificar por origen del dato**: `Email::create($input)` es culpa del cliente (400);
  `TokenExpiration::fromString($filaBD)` es dato corrupto (500). La convención `create()` vs
  `fromString()` ya codificaba la distinción
- **El front actúa sobre el `code`, muestra el `msg`.** Ramificar leyendo texto no es contrato
- `ExceptionContextInterface` (en `Shared/Domain/`): el handler pregunta *"¿traes contexto?"* sin
  conocer ninguna clase concreta. La **excepción** etiqueta sus datos (`['missingFields' => ...]`),
  no el handler
- Los adaptadores traducen las excepciones de sus librerías (`JWTVerify` no deja escapar Firebase)

### HTTP
- `Request` (`Shared/Infrastructure/Http/`) concentra toda lectura del entorno: método, ruta, body,
  query, ip, userAgent, cabecera Authorization. Ningún controller toca superglobales
- Mutable solo en `setUserId()` (lo puebla el middleware). Es singleton por petición vía el Container,
  por eso middleware y controller comparten el objeto
- `create()` desde superglobales / `reconstitute()` para pruebas — mismo patrón que las entidades
- Un cuerpo que no sirve queda en `null`: vacío, JSON inválido o cortado, `null`, y también un número, un
  texto o un booleano sueltos (JSON válido, pero sin campos). Las rutas que leen campos responden 400
  `INCOMPLETE_PAYLOAD`; las demás no se enteran. Una lista JSON sí llega como array, y `PayloadValidator`
  la trata como un cuerpo al que le faltan todos los campos (decidido el 2026-12-07)
- Controllers = adaptadores primarios: validar payload → traducir a DTO → invocar Use Case → responder.
  Sin try/catch: las excepciones suben al handler del bootstrap
- `HandlerInterface` (`execute(): void`) la implementan controllers **y** middlewares; los routers tipan
  ambos como `class-string<HandlerInterface>`, y de ahí PHPStan infiere el tipo que devuelve `Container::get()`
- `PayloadValidator` valida **presencia y tipo**: cada campo esperado está (`isset`) y es texto (`is_string`);
  los VOs validan **validez**. Lo que falta sale como 400 `INCOMPLETE_PAYLOAD` y se mira primero; lo que no
  es texto, como 400 `INVALID_INPUT` (`InvalidInputException`, el mismo que un valor inválido), con los
  campos en el mensaje para el log y sin los valores. Se eligió no crear un `code` propio: un front legítimo
  nunca manda una lista donde va un texto, así que no necesita otra salida. Se descartó atrapar `TypeError`
  en `HandlerExceptions` (un bug nuestro saldría como culpa del cliente). Precio: un número o un booleano
  (`"rawPassword": 12345678`), que PHP convertía en texto, ahora es un 400 (decidido el 2026-12-07)
- `PayloadValidator::validateList()` para un campo que es una lista (las entradas de una rutina): falta →
  400 `INCOMPLETE_PAYLOAD`; no es una lista JSON (también un objeto) → 400 `INVALID_INPUT`. Lo de dentro lo
  valida el lector de cada contexto (`RoutineEntriesJson`) (2026-12-07)
- `PayloadValidator::validateOptional()` para los campos opcionales (notas y enlace de un ejercicio): pueden
  faltar o venir en `null`, y si traen algo tiene que ser texto, con el mismo 400 `INVALID_INPUT` (2026-12-07)
- `PayloadValidator::validateBool()` para un sí/no (si un ejercicio es unilateral): falta o `null` → 400
  `INCOMPLETE_PAYLOAD`; lo que no es un booleano JSON (`"true"`, `1`, `0`) → 400 `INVALID_INPUT`, sin
  conversiones. `false` cuenta como presente (2026-12-11)
- **`Request::create()` deja el User-Agent como UTF-8 válido de 500 caracteres como mucho**: `mb_scrub` cambia
  los bytes inválidos por "?" y `mb_substr` corta por caracteres, no por bytes. Es lo que cabe en
  `refresh_tokens.userAgent`, y así la entidad y cualquier uso futuro (un `json_encode` de las sesiones
  activas) reciben texto válido. Se eligió frente a recortar en el repositorio (la entidad llevaría un valor
  que no se puede guardar) y frente a un 400 (un dato que solo se muestra no debe impedir entrar). Precio:
  `Request` conoce el largo de una columna (constante `USER_AGENT_MAX_LENGTH`), y si la columna cambia hay
  que cambiarla. En PHP 8.3 `mb_substr` ya limpia los bytes por su cuenta (el mutante "sin `mb_scrub`"
  sobrevive); se deja explícito porque la documentación no lo promete. `reconstitute()` no lo limpia: los
  tests le pasan lo que quieren (decidido el 2026-12-07)
- **Los tokens de verificación van en el cuerpo JSON de un POST** (campo `confirmation`), nunca en la query:
  el servidor web escribe la URL en su registro de accesos. `/auth/confirm` y `/auth/verify-reset-token` son
  POST aunque la segunda no cambie nada, porque un GET no lleva cuerpo; por GET dan 404. Los controllers no
  leen el token de la query ni aunque venga en los dos sitios, y `ResetPassword` valida sus dos campos de una
  vez. Precio aceptado: los enlaces de los correos enviados antes dejaron de funcionar (decidido el 2026-12-07)
- **`CheckAuthMiddleware` lee la cabecera como dice el RFC 6750**: `Bearer` sin distinguir mayúsculas, uno
  o más espacios (no tabuladores), el token y nada más; los espacios de los extremos no cuentan (RFC 9110).
  Lo que venga tras el token invalida la cabecera. La expresión termina en `\z`, no en `$`, que aceptaría un
  salto de línea final. No se valida el juego de caracteres del token (lo rechaza el validador del JWT)
  (decidido el 2026-12-07)
- Rutas: `Router` orquestador + un router por bounded context. Cada ruta declara controlador y
  `middlewares` (opción "opt-in"; ver deuda)
- `RequiresAuthenticationInterface` (marcador, en Shared): el bootstrap avisa si un controller que
  exige autenticación quedó en una ruta sin middleware

### Autorización
- Autorización **gruesa** (¿hay sesión?) en el middleware; **fina** (¿este usuario puede esto?) en el
  caso de uso, porque depende de los datos
- Los tres endpoints de sesión (Logout, LogoutAll, Refresh) derivan la identidad del refresh token en
  cookie httpOnly. **Nunca de un id que mande el cliente** (así se cerró un IDOR en LogoutAll)
- `Logout` y `LogoutAll` son **idempotentes**: sin cookie, o con una sesión que ya no existe, responden
  éxito y borran la cookie si la había. Precio aceptado en `LogoutAll`: en esos casos responde "Todas las
  sesiones han sido cerradas" sin cerrar ninguna, porque sin la sesión no se sabe de quién son. Desde la detección
  de reutilización (2026-12-07), una cookie ya rotada todavía dice de quién es: `LogoutAll` con ella cierra
  todas las sesiones, también la del ladrón, mientras el token no haya caducado. `Logout` con una cookie ya
  rotada también cierra todas (ver abajo). Se descartó mantener
  el 401 `TOKEN_INVALID` (decidido el 2026-12-07)
- **`Logout` con una cookie ya usada para renovar es una reutilización**, como en `Refresh`: cierra todas las
  sesiones del usuario, no solo esa fila. Un navegador normal guarda la cookie nueva al renovar, así que si
  llega la vieja otro renovó con una copia. Borrar solo esa fila dejaba viva la sesión del ladrón y, sin la
  cookie vieja, nadie volvía a presentar el token para detectarlo. La respuesta sigue siendo el 200 de
  siempre y no queda nada en el log (`Logout` no lanza). Precio: un navegador legítimo con una cookie ya usada
  (respuesta de refresh perdida, dos pestañas) cierra al salir los demás dispositivos; su siguiente refresh ya
  lo haría (decidido el 2026-12-07)
- `LogoutAll` borra la cookie **al final**, después de cerrar las sesiones: si la base falla, la cookie se
  queda y un segundo intento todavía funciona. Borrada antes, ese segundo intento respondería éxito sin
  cerrar nada. `Logout` la borra primero; ahí un fallo deja una sesión guardada que ya nadie puede usar
  desde ese navegador
- `RegisterUser` fija `RoleType::User` en su propio código, sin parámetro: un endpoint público no
  debe tener ningún camino que otorgue privilegios
- `RegisterUserWithRole` sí recibe el rol, pero verifica `hasRole(Admin)` del solicitante
- Un admin lleva también el rol de usuario (redundancia en datos a cambio de comprobaciones simples)

### Contenedor de DI
- Config dividida: `ContainerConfig` orquesta; `SharedContainerConfig` (6 bindings transversales) y
  `AuthContainerConfig`. `Shared` conoce que Auth existe, no sus 40 clases
- **Auto-wiring**: lo no registrado se resuelve por Reflection. Solo se registran decisiones reales
  (puerto → adaptador) y callables con configuración
- Resolución de parámetros — invariante: **exactamente un valor por parámetro** (`newInstanceArgs`
  es posicional). Cascada: tipo simple no nativo → resolver / valor por defecto / null si es nulable /
  excepción nombrando clase y parámetro
- `getName()` sobre `ReflectionNamedType`, no el cast: `__toString()` devuelve `"?Foo"` — sirve para
  mostrar, no para buscar
- `isInstantiable()` cubre interfaz, abstracta y constructor privado de una vez
- Detección de ciclos con `$inProgress[]` limpiado en un `finally`; la clave es `$targetClass` porque
  `$implementation` puede ser un Closure
- Instancias cacheadas por petición (PHP es shared-nothing: no hay estado entre peticiones). De eso
  dependen las transacciones: `TransactionManager` y los repositorios reciben la **misma** `\PDO`

### Frontend
- Varias páginas, sin router: cada URL es un HTML y el navegador hace de router. El equivalente de un
  guard de ruta es una función que cada página protegida llama al cargar (`me()`); es opt-in, igual que
  los middlewares del backend
- Componentes como Custom Elements **sin Shadow DOM**, para que `app.css` (global, BEM) los estilice.
  Se construyen con `createElement` + `textContent`, nunca `innerHTML` con datos
- Cada componente pinta en `connectedCallback` y empieza con `replaceChildren()`: puede ejecutarse varias
  veces y debe dejar siempre lo mismo. Cada módulo importa sus propias dependencias
- Los Custom Elements se reservan para lo que comparten varias páginas (header, footer, navegación). El
  contenido propio de una página lo pinta su script: el perfil vive en `me.js`, no en un `<jk-profile>`.
  Como la copia guardada solo se valida por estructura, la página tolera campos ausentes (pinta un guion).
  `ROLE_LABELS` en `me.js` traduce los valores de `RoleType` a texto; un rol desconocido se muestra tal
  cual (decidido el 2026-12-05)
- **Menú de hamburguesa en `jk-header`** por debajo de 768px (el mismo corte que el resto del CSS, que es
  mobile-first). El estado abierto/cerrado vive en un solo sitio, el `aria-expanded` del botón: lo escribe
  el componente, lo lee `app.css` (`.header__toggle[aria-expanded="true"] + .header__menu`) y lo anuncian
  los lectores de pantalla. Escape cierra y devuelve el foco al botón. No se cierra al hacer clic fuera.
  El header marca su navegación con `header__nav` para plegar solo esa y no la del footer
  (decidido el 2026-12-05)
- En `app.css` el orden importa cuando dos clases pesan lo mismo: `.header__logout` va después de `.btn`
  para poder cambiarle relleno y tamaño de letra, igual que `.form__btn--primary`
- El botón de cerrar sesión vive en `jk-header`, no en `jk-navigation`: el footer también pinta la
  navegación y el botón saldría dos veces. Se apaga mientras responde el servidor (decidido el 2026-12-05)
- **El enlace del correo lleva el token tras `#`** (`…/confirm-account.html#confirmation=<token>`): el
  navegador no manda el fragmento al servidor, así que tampoco queda en el registro del servidor del front.
  La página lo lee de `location.hash`, limpia la barra con `history.replaceState` antes de pedir nada y
  recarga ante `hashchange` (otro enlace pegado en la misma pestaña). Front y API se despliegan juntos: un
  JS viejo en caché mandaría el token en la URL (decidido el 2026-12-07)
- **El token del enlace se guarda en `sessionStorage` hasta usarlo** (`frontend/shared/link-token.js`, una
  clave por página): una recarga no lo pierde (en el móvil, salir al gestor de contraseñas recarga). Se
  borra al gastarlo o cuando el servidor responde 401; sin respuesta del servidor se queda. Un enlace nuevo
  manda sobre el guardado. Se eligió frente a limpiar la barra solo tras usarlo (el token se quedaría a la
  vista y en el historial). Precio: el token es legible por JS de la página durante 30 minutos como mucho,
  igual que el access token (decidido el 2026-12-07)
- **El refresh va de una pestaña en una** (`refreshOneTabAtATime()` en `api.js`): la petición se hace
  dentro de un candado con nombre de la Web Locks API (`jkapp-refresh`), que comparten las pestañas del
  mismo origen. La segunda espera; cuando le toca, el navegador ya guardó la cookie nueva y renueva con esa,
  en vez de presentar la usada y cerrar todas las sesiones. Sin `navigator.locks` (navegador antiguo o http
  fuera de localhost) se renueva sin candado. Precio: una renovación más por pestaña, y si un refresh se
  cuelga las demás pestañas esperan (decidido el 2026-12-07)
- **La página de confirmar cuenta pide la contraseña** antes de llamar a `/auth/confirm` (no confirma sola al
  cargar). Decide por el `code`: con `BAD_CREDENTIALS`, o sin respuesta del servidor, avisa y deja el
  formulario para repetir con el mismo enlace; con otro 401 (enlace que no vale) manda a pedir otro correo. El
  enlace "Recupérala" es la salida de quien no conoce la contraseña (decidido el 2026-12-07)
- Access token en `sessionStorage` (por pestaña). Una pestaña nueva lo recupera con `/auth/refresh`, que
  solo necesita la cookie httpOnly. Se descartó `localStorage` para el token por la guía de OWASP
- Copia del perfil en `localStorage` con fecha, solo para mostrar: nunca decide permisos. El guard no se
  fía de ella si la pestaña no tiene access token. Se borra en login, logout y refresh fallido
- Esa copia se valida por **estructura** (JSON válido, `saved_at` numérico, `profile` objeto), no por
  campos: así `api.js` no necesita saber qué lleva un perfil. También se descarta si `saved_at` es una
  fecha futura (reloj adelantado al guardar), porque no caducaría. La que no pasa se borra y se pide el
  perfil al servidor (decidido el 2026-12-05)
- **`me()` informa, la página decide.** Devuelve siempre `{ state }` y nunca lanza: `'ok'` (con `profile`),
  `'no-session'` (401) o `'error'` (servidor caído, 500, respuesta ilegible; la sesión puede seguir viva).
  Mismo estilo que `fetchAPI`. `api.js` no pinta interfaz: el aviso lo muestra cada página
  (decidido el 2026-12-05)
- **`refresh()` solo informa; quien manda al login es `fetchAPI`**, en un único lugar, para que cualquier
  petición futura lo herede. `refresh()` es el único dueño de la nota `refreshInProgress` (no recibe
  parámetros). El login usa `hasSession()`, que le pregunta a `refresh()` directamente y tampoco redirige:
  la página decide ir a la app. No pasa por `me()` porque eso provocaba un bucle de recargas (decidido el
  2026-12-05)
- **`refresh()` distingue tres salidas** (`{ state, response }`): `'ok'` guarda el token; `'no-session'`
  (solo un 401) limpia token y copia y `fetchAPI` manda al login; `'error'` (500, servidor caído) no borra
  nada ni redirige, y `fetchAPI` devuelve esa respuesta fallida, así `me()` da `'error'` y la página avisa.
  `hasSession()` con error deja a la persona en el login sin borrar nada. Se descartó dejarlo como estaba:
  un 500 pasajero durante el refresh cerraba la sesión de la pestaña (decidido el 2026-12-07)
- **Un 401 en la petición repetida justo después de renovar es sesión terminada**: `fetchAPI` limpia y manda
  al login (solo reintenta una vez). Sigue siendo el único sitio que redirige; se descartó que lo hiciera
  `me()` (decidido el 2026-12-07)
- `fetchAPI` refresca ante `ACCESS_TOKEN_EXPIRED` en cualquier ruta, y ante `TOKEN_INVALID` **solo** en
  `/auth/me`: el backend usa ese mismo `code` para los tokens de verificación (confirmar cuenta,
  recuperar contraseña), y refrescar ahí mandaría al login a un visitante anónimo

### Tests
- `tests/` **replica la estructura de `src/`** (`tests/Auth/Domain/ValueObject/EmailTest.php` prueba
  `src/Auth/Domain/ValueObject/Email.php`). La capa ya va en la ruta y de ella sale la suite de
  `phpunit.xml`: `Domain` y `Application` sin base de datos ni red; `Infrastructure` va en la suite
  `integration`, que prueba cada adaptador con lo que usa de verdad (hoy `PasswordHash` con Argon2id real,
  unas decenas de milisegundos por verificación). Se descartó separar primero por tipo (`tests/Unit/...`)
  porque repetía la clasificación que ya dan las capas (decidido el 2026-12-07)
- La suite `domain` junta el dominio de todos los contextos (`tests/Auth/Domain`, `tests/Shared/Domain`):
  un bounded context nuevo suma su carpeta en `phpunit.xml`
- Un value object que delega su regla en otro (`UserId`, `RoleId` y `TokenId` en `UUIDv7`) solo prueba
  que la usa, con `#[UsesClass]`; los casos de la regla van en el test del que la tiene
- Lo que depende de la hora se prueba sin reloj falso: se acota entre un "antes" y un "después" medidos en
  el test (caducidad de un token nuevo) o se usan fechas lejos del límite (un minuto antes o después)
- Excepción (2026-12-07): `WorkoutPeriod::create()` recibe el "ahora" como parámetro, y su test pasa uno fijo
  para probar los límites exactos (5 minutos, 30 días). El caso de uso le pasa el reloj real, y su test
  comprueba con fechas lejos del límite que no le pasa otro. Dos fechas que se comparan salen de una misma
  lectura del reloj (`iso($relative, $from)`): si no, entre una lectura y otra puede cambiar el segundo y el
  test falla a veces. En el front no hay otra forma: `workout.test.mjs` sustituye `Date.now` y `setInterval`.
  Lo mismo con `TrainingStats::of()` (2026-12-12): su test pasa un "ahora" fijo, y el de `GetTrainingStats` usa
  fechas que caen siempre en el mismo sitio sea cual sea el día (hace 10 días está siempre en las 4 semanas de la
  media; hace 8 semanas, nunca)
- **Casos de uso con dobles escritos a mano, sin mocks** (decidido el 2026-12-07). Se comprueba el
  resultado ("el usuario quedó verificado"), no las llamadas ("se llamó a `save()`"), para que los tests
  no se rompan al reorganizar el código. Es la escuela "clásica" (Fowler, *Mocks Aren't Stubs*) y lo que
  recomienda *Software Engineering at Google*; los mocks de PHPUnit son más comunes en la industria, y se
  descartaron por eso mismo. Detalles:
  - Viven en `tests/Doubles/`, con la ruta del puerto que implementan
    (`tests/Doubles/Auth/Domain/Repository/InMemoryUserRepository.php`). No están en ninguna suite
  - **Fake** (`InMemory…`): funciona de verdad, en memoria. **Espía** (`…Spy`): solo anota lo que recibe,
    para los efectos hacia fuera (transacción; después correo y eventos)
  - Los fakes guardan y devuelven **copias rehechas con `reconstitute()`**, como el repositorio real al
    leer de MySQL. Comprobado: sin copias, un caso de uso que olvida `save()` pasa los tests
  - Un fallo de infraestructura se provoca con una subclase anónima del fake (por eso no son `final`),
    no con interruptores dentro del fake
    - Límite: el fake no hace cumplir lo que hace MySQL (email único, claves foráneas, rollback real). Que
    fake y adaptador se comporten igual lo cubren, desde el 2026-12-07, los tests de contrato de la suite
    `integration`; las diferencias que quedan están anotadas en esos tests
  - Excepción a ese límite: `InMemoryUserRoleRepository` sí rechaza asignar un rol que el usuario ya
    tiene, como la clave primaria de `user_roles`. Aceptarlo en silencio escondió un bug real en
    `RegisterUserWithRole`. Cuando una regla de la base puede romper un caso de uso, el fake la copia
  - Los puertos cuyo adaptador real es lento o externo también llevan fake: `FakePasswordHash` (su "hash"
    es la contraseña con un prefijo `hash:actual:` o `hash:viejo:`, así cada test elige si hay rehash) y
    `FakeTokenGenerator` (devuelve `access-token:<userId>`). Los tests de aplicación no dependen de
    infraestructura; el hashing y la firma reales los prueban sus adaptadores (decidido el 2026-12-07)
  - Un doble puede tener un método solo para los tests cuando el puerto no deja consultar o preparar algo
    (`InMemoryRefreshTokenRepository::count()`; `CookieManagerSpy::browserSends()`, la cookie que trae el
    navegador, que no cuenta como pedida por la app)
  - `InMemoryRoleRepository` nace vacío, como la tabla antes de `seed-roles`: cada test guarda los roles
    que necesita. `InMemoryUserRoleRepository` recibe el de roles y le pregunta, igual que el adaptador
    real hace un JOIN con `roles`. `EventDispatcherSpy` anota los eventos y no llama a ningún listener,
    así ningún test manda un correo
  - **Un colaborador compartido tiene su propio test** (`CreateUserServiceTest`, en
    `tests/Auth/Application/Service/`) con lo que crea. Los casos de uso que lo usan lo montan de verdad,
    con los fakes debajo, y solo prueban lo suyo: transacción, eventos y autorización. Así las reglas de
    "qué es una cuenta nueva" no se repiten en `RegisterUser`, `RegisterUserWithRole` y `CreateAdminUser`
  - En ese colaborador los fallos solo comprueban la excepción. Que no quede nada guardado lo da la
    transacción de quien llama, y lo que se comprueba ahí es que se pidió el rollback: el fake no deshace
  - El orden entre dos espías (el evento sale después del commit) se comprueba con una subclase anónima
    del espía de eventos que anota qué llevaba la transacción en ese momento
- La suite `integration` es todo lo de `Infrastructure` (`tests/Auth/Infrastructure` y
  `tests/Shared/Infrastructure`): repositorios contra MySQL, la capa HTTP en proceso y con servidor real,
  controllers, listeners y `PasswordHash` (2026-12-07)
- **Base de tests** en `tests/Support/Database/` (`TestDatabase`, `TestDatabaseName`, `Rows`). Seguro en dos
  mitades: el nombre, antes de conectar, y `SELECT DATABASE()`, antes de entregar la conexión. Sin MySQL los
  tests fallan, no se saltan. Repositorios y `TransactionManager` reciben la misma `\PDO` (2026-12-07)
- `tests/Support/` es apoyo que no es un doble y no entra en ninguna suite. `tests/Contracts/` tiene una
  clase abstracta por puerto con los casos compartidos, y en `tests/Auth/Infrastructure/Persistence/` cada
  puerto tiene dos clases concretas: la del adaptador de MySQL y la del fake (`InMemory…RepositoryTest`). Lo
  que solo hace MySQL va en el test del adaptador. Son excepciones a "replica la estructura de `src/`", igual
  que `StoredDatesTest` y los tests del apoyo; los tests de dobles y de apoyo llevan `#[CoversNothing]`
- `InMemoryRoleRepository` e `InMemoryVerificationTokenRepository` rechazan filas repetidas, como la base;
  `InMemoryUserRepository` rechaza una cuenta nueva con un email ya usado con `EmailAlreadyExistsException`,
  como el adaptador (el contrato lo exige a los dos).
  `InMemoryRefreshTokenRepository::count()` cuenta todas las filas y `liveCount()` las sesiones con las que
  todavía se puede renovar
- **Servidor real**: lo que solo existe en una petición (cabeceras, cookies, CORS, cuerpo JSON) se prueba con
  un `php -S` por clase de test (`tests/Support/Http/LocalServer`, en un puerto libre que da el sistema) y
  scripts en `tests/Support/Http/fixtures/` que ejecutan la clase real. La configuración le llega por el
  entorno del proceso hijo, nunca por `.env`. Si la clase también tiene test en proceso, el de servidor se
  llama `…OverHttpTest`
- **Controllers**: controller y caso de uso reales sobre los dobles. La petición con
  `Request::reconstitute()`, la salida de `Response::send()` capturada con `ob_start()` y el status con
  `http_response_code()`, que es estado global y se devuelve a 200. El test del controller solo fija lo suyo:
  campos exigidos, de dónde sale cada dato, la respuesta y que no atrapa excepciones. Las contraseñas de
  prueba empiezan y acaban en espacio, para que un recorte se note
- **Dos peticiones a la vez contra MySQL** se prueban con un proceso hijo
  (`tests/Support/Database/fixtures/`), que se conecta a la base de tests con
  `TestDatabase::connectionForAChildProcess()`: el nombre le llega en `DB_TEST_NAME` y pasa el mismo seguro,
  sin pedir el turno ni reconstruir la base. El test espera a verlo parado en la lista de procesos de MySQL
  antes de confirmar su propia transacción (2026-12-07)
- `error_log` se desvía dentro del método de test, no en `setUp()`: PHPUnit 12.5 lo desvía antes de cada
  test y pisa el de `setUp()`. Un test cuyo código escribe en el log sin desviarlo sale "risky"
- La tabla de errores se prueba con una fila por excepción y una guarda que lee `HandlerExceptions::$code_map`:
  registrar una excepción nueva obliga a añadir su fila. `AuthRouterTest` recorre la tabla de rutas entera:
  un controller con `RequiresAuthenticationInterface` no puede quedar en una ruta sin `CheckAuthMiddleware`
- Dobles añadidos el 2026-12-07: `MailerSpy` (anota los correos) y `FakeTokenValidator` (pareja de
  `FakeTokenGenerator`; el token caducado se pide con `expiredTokenFor()`)
- **Un bug encontrado y sin decidir** se deja como test que afirma lo correcto, marcado como incompleto con
  la explicación (`phpunit.xml` muestra los detalles). La marca es condicional: solo marca mientras el
  síntoma siga, así desaparece sola al arreglarlo. La forma fija (`markTestIncomplete()` al empezar y
  `@phpstan-ignore deadCode.unreachable`) solo la usaba `RouterTest` y se fue con su arreglo (2026-12-07)
- **Dos ejecuciones a la vez sobre la misma base de tests: la segunda falla al momento** con el motivo y el
  comando para usar otra (`DB_TEST_NAME`), sin tocar nada. Se descartó esperar el turno: una ejecución
  parada parece colgada (comprobado el 2026-12-07)
- PHPUnit fija `date.timezone=UTC` en `phpunit.xml`, como los bootstraps (2026-12-07)
- Tests de controllers: `tests/Support/Http/RunsControllers` (trait), en los 12 de Auth y en las bases de
  Training. Da `startCapturing()`/`stopCapturing()` (para `setUp`/`tearDown`), `runController()`,
  `failureOfController()`, `sentJson()` y `assertNothingWasSent()`. Los nombres llevan "Controller" porque
  `run()` es un método final de `TestCase`. Los de Training heredan de `ExerciseControllersTestCase` o
  `RoutineControllersTestCase`, que montan los fakes y ponen el usuario en la petición con `setUserId()`,
  como `CheckAuthMiddleware`. Pasar Auth al trait no cambió el número de tests ni de aserciones (2026-12-07)
- **El nombre de la cookie de sesión vive en `RefreshTokenCookie::NAME`** (`Auth/Application/Security/`), y
  lo usan `Login`, `Refresh`, `Logout` y `LogoutAll`. **Los tests conservan el literal `'refreshTokenJKApp'`**
  a propósito: cambiar el nombre cierra todas las sesiones abiertas, y eso tiene que romper un test. Se
  descartó usar la constante también en los tests (el cambio pasaría sin avisar) (decidido el 2026-12-07)
- **El front se prueba en Node, en `tests/frontend/`** (`composer test-frontend`, que ejecuta `run.mjs`):
  un `.test.mjs` por pieza, con un navegador de mentira y un servidor falso, Node ≥ 18 y sin npm. Lo mínimo
  común (contar fallos, cargar el módulo de cero, callar los `console.log`) está en `support/harness.mjs`;
  cada arnés monta su propio navegador de mentira (juntarlo en un módulo queda como deuda). No prueban el CSS
  ni un navegador real. Se descartó dejarlos fuera del repositorio, donde se perdían (decidido el 2026-12-07)
- Namespace `Tests\` en `autoload-dev`: el autoload de producción no carga los tests
- Configuración estricta: deprecations, notices, warnings y tests "risky" cuentan como fallo, y cada clase
  declara qué cubre con `#[CoversClass]`
- Nombres de los métodos en inglés y en forma de frase (`it_rejects_a_malformed_email_as_client_input`),
  porque `--testdox` los convierte en la lista legible. Los nombres de los data sets, en español
- Un test que destapa un bug del dominio se reporta al usuario y se decide aparte; el test no se ajusta
  para que pase. Si se decide corregir, el test va primero: debe fallar contra el código actual y pasar
  con el arreglo
- Un test nuevo se comprueba rompiendo a propósito el código que prueba: si no falla, no prueba nada
- PHPStan no analiza `tests/` (no está en `phpstan.neon`); el primer test sí pasa limpio a nivel 7

### Training (decidido por el usuario el 2026-12-07, salvo lo marcado como de Claude)
- **Ejercicios propios de cada usuario, sin API externa.** Se miraron catálogos públicos con GIF o vídeo
  (ExerciseDB, wger, free-exercise-db) y se descartaron para no depender de terceros
- Un ejercicio tiene **nombre** (obligatorio), **notas de ejecución** y **enlace a un vídeo o GIF** (los dos
  opcionales). La app no guarda archivos: se descartó la subida de imágenes por su coste en seguridad
- **Ejercicios unilaterales** (decidido por el usuario el 2026-12-11): un ejercicio lleva `unilateral` (se hace
  con un lado y después con el otro: curl a una mano, zancada), en el alta y **editable** después. Cambiarlo
  afecta desde ese momento a todas las rutinas que lo usan. **La rutina guarda las series por lado** (4) y en "Mis
  rutinas" un aviso dice "× 2 lados = 8"; **al entrenar** se pintan 8 casillas en pares, "Serie 1 · izquierda",
  "Serie 1 · derecha"… Se descartaron guardar 8 en la rutina y numerar las 8 casillas sin lado
- Decidido por Claude (revisable), unilaterales: **izquierda primero**; `unilateral` es un booleano JSON
  **obligatorio** al crear y editar (front y API se despliegan juntos); en MySQL `TINYINT(1)` y al leer, un valor
  que no es 0 ni 1 es `CorruptedPersistedDataException`; en `localStorage` la clave de una casilla unilateral es
  `"entrada-serie-lado"` (`"0-2-L"`) y la de una bilateral sigue siendo `"0-2"`; al cargar la página de entrenar
  se quitan de la sesión en curso las marcas que ya no tienen casilla (rutina editada o ejercicio que cambió de
  tipo)
- **Dos agregados**: `Exercise`, reutilizable en varias rutinas, y `Routine`, dueña de sus entradas (ejercicio
  + series + rango de repeticiones + peso opcional, en orden). Las entradas se cambian editando la rutina,
  que se manda **entera** (nombre + lista completa). Se descartaron un solo agregado (el ejercicio copiado en
  cada rutina) y tres (entradas con CRUD propio)
- Repeticiones como **rango** (8-12; un número fijo es 10-10); peso opcional en kg
- **No se borra un ejercicio que está en alguna rutina**, respaldado por `ON DELETE RESTRICT`. Se
  descartaron el borrado en cascada y el archivado. Desde la entrega 2 (2026-12-07) responde 409
  **`EXERCISE_IN_USE`** con `data.routines` = los nombres de las rutinas del usuario que lo usan (vía
  `ExceptionContextInterface`; el mensaje del log solo lleva cuántas). `DeleteExercise` pregunta a
  `routineNamesUsing()` dentro de la transacción; si una petición simultánea lo cuela, el adaptador traduce el
  1451 de `FK_training_routine_entries_exercises` (y solo esa) a la misma excepción, sin nombres, y el front
  muestra un aviso genérico. Se prefirieron los nombres a "en cuántas", decidido antes: dicen más y son
  del usuario
- Rutinas, decidido con el plan de la entrega 2 (2026-12-07):
  - **Cuerpo con lista y números**: `PayloadValidator::validateList()` exige que el campo sea una lista JSON
    (no un objeto); cada entrada la lee `RoutineEntriesJson` en el controller: objeto con `exerciseId`
    (texto), `sets`, `repsMin` y `repsMax` (enteros JSON) y `weightKg` opcional (número o `null`). Un tipo
    equivocado es 400 `INVALID_INPUT`, con el índice y el campo en el log, sin el valor. Los rangos los
    validan los value objects. Se descartaron los números como texto y una librería de JSON Schema
  - **Límites**: nombre con las reglas del de un ejercicio (`RoutineName`, 1-60, único por usuario, misma
    collation, 409 `UNIQUE_EXCEPTION` por el índice `UQK_training_routines_owner_name`); **de 1 a 30
    entradas** (no se guarda vacía); un ejercicio puede repetirse; series 1-20; repeticiones 1-100 con
    mínimo ≤ máximo; peso mayor que 0 y hasta 1000 kg con 2 decimales como mucho (sin peso = peso corporal).
    El peso va en el dominio en centésimas (entero, sin errores de coma flotante), en MySQL `DECIMAL(6,2)` y
    sale como número JSON (`22.5`)
  - **El listado trae todo**: `GET /training/routines` devuelve cada rutina con sus entradas en orden y, en
    cada una, el ejercicio (`id`, `name`, `videoUrl`). Sin endpoint para una rutina suelta. Rutas:
    `POST /training/routines/create|update|delete`, con el id en el cuerpo, como los ejercicios
  - **Ejercicio de una entrada que no existe o es ajeno: 400 `INVALID_INPUT`**, colapsados para no revelar
    ids ajenos. Se descartó 404, que en el front ya significa "la rutina que editabas ya no existe". Lo
    comprueba `RoutineEntriesOfOwner` (servicio de aplicación, como `CreateUserService`: no abre
    transacción), que comparten `CreateRoutine` y `UpdateRoutine` con `findByIdsAndOwner()` del repositorio
    de ejercicios
  - **Orden**: la posición es el de la lista enviada, guardado en `position` (clave primaria `routineId,
    position`); editar borra y reinserta todas las entradas en la misma transacción. En el front, ↑/↓ (se
    descartó arrastrar y soltar por la accesibilidad con teclado)
  - **Una cuenta con rutinas no se puede borrar a mano** (comprobado en MySQL y fijado por un test): las
    cascadas `users → ejercicios` y `users → rutinas → entradas` chocan con el `RESTRICT` de `entradas →
    ejercicio` (error 1451). Se mantiene el `RESTRICT`: hoy ninguna función de la app borra cuentas, y quien
    lo haga a mano borra antes las rutinas del usuario. Se descartó `CASCADE` en la base con la regla solo
    en la app
- El front de "Mis rutinas" (`frontend/Training/Routines/`) copia el patrón de "Mis ejercicios" y reutiliza
  su CSS. Valida en el navegador las mismas reglas que el servidor y manda los números como números JSON (el
  peso acepta coma decimal). Decide por el `code`: `UNIQUE_EXCEPTION` bajo el nombre; `INVALID_INPUT` (lo más
  probable: otra pestaña borró un ejercicio) avisa bajo las entradas, recarga los ejercicios y conserva lo
  escrito; `NOT_FOUND` al editar vuelve al alta y recarga. Sin ejercicios, el formulario se oculta y se
  enlaza a "Mis ejercicios" (2026-12-07)
- **Entrenar una rutina** (entrega 4, decidido por el usuario con el plan el 2026-12-07):
  - **Dos relojes**: el **descanso**, grande, con "Reiniciar", que no se guarda; y la **duración de la
    rutina**, de "Iniciar rutina" a "Terminar rutina", que es lo que se guarda. Se descartó un solo reloj:
    reiniciarlo para medir un descanso perdería la duración total
  - **Marcar una serie reinicia el descanso** (terminas la serie, la marcas y cuenta el descanso); desmarcarla
    no lo toca. Se descartó reiniciar solo a mano
  - **El descanso empieza parado en 0:00** (cambiado por el usuario el 2026-12-08, al verlo correr nada más
    abrir la página). Lo pone en marcha su botón, que dice "Iniciar" y en marcha pasa a "Reiniciar", o marcar
    una serie. "Iniciar rutina" no lo toca: el primer descanso llega tras la primera serie. Terminar o
    descartar la sesión lo vuelve a dejar parado. En `localStorage`, `restStartedAt` es `null` mientras está
    parado. Se descartaron arrancarlo con "Iniciar rutina" y arrancarlo solo con su botón (marcar una serie
    dejaría de reiniciarlo)
  - **El tiempo lo mide el navegador** y se manda en un solo POST al terminar (`{routineId, startedAt,
    endedAt}`, ISO 8601 UTC): un gimnasio sin cobertura solo afecta al guardar, y se puede reintentar. Se
    descartó que el servidor marque inicio y fin con dos peticiones (hace falta red al empezar y una sesión
    abandonada se queda abierta en la base)
  - **Qué se guarda**: el agregado `Workout`, con dueño, rutina, una **copia del nombre de la rutina**, inicio y
    fin (la duración se calcula), y desde la entrega 6 (decidido por el usuario el 2026-12-11) **una copia de
    todas las entradas de la rutina tal como eran ese día** (`WorkoutEntry`: `exerciseId` nulable, nombre del
    ejercicio, si era unilateral, series, rango y peso planeados) **con las casillas marcadas** (`CompletedSet`:
    serie, lado y repeticiones de 1 a 100 u omitidas; desde la entrega 7, también el peso levantado). Hasta entonces las casillas no se guardaban. Nace de la rutina
    (`Workout::record()`), que le da el dueño: no puede ser de otro. No cambia después de guardarse (el repositorio
    solo inserta). Dos tablas nuevas (migración `013`; la `011` no se tocó); borrar el ejercicio deja la entrada sin
    `exerciseId` (`SET NULL`) y con su nombre
  - **El navegador manda `{entry, set, side, exerciseId, reps, weightKg}` por casilla marcada** (`completedSets`) y nunca
    nombres. El servidor arma la copia desde la rutina y los ejercicios guardados y comprueba que en la posición
    `entry` está ese `exerciseId`, que la serie existe, el lado y que ninguna se repite: si no cuadra (la rutina o el
    ejercicio cambiaron mientras se entrenaba), 400 `INVALID_INPUT` y no se guarda nada. Se puede guardar sin
    casillas. `side` es `"left"`/`"right"` en un unilateral y `null` en un bilateral (en la base `ENUM('both',
    'left','right')`, dentro de la clave primaria). Las repeticiones se escriben solo en una casilla marcada
  - **Historial plegable** en la página: "fecha · duración · 14/16 series" (cuenta casillas: 4 series unilaterales
    son 8) y, al desplegar, una línea por ejercicio ("Curl: izq 10 × 12,5 kg, — · der 10, 8"; — es una serie marcada
    sin repeticiones y, sin "× kg", una sin peso). Una sesión sin entradas (de antes de la `013`) sale solo con la línea
  - **Peso real por serie** (decidido por el usuario el 2026-12-12): cada serie marcada guarda el peso que se levantó,
    que puede no ser el de la rutina; es opcional, como las repeticiones. Se descartó un solo peso por ejercicio en
    cada sesión (no cubre las series de aproximación ni bajar de peso). **Al marcar una serie, el campo sale con el
    peso de la última serie que marcaste de ese ejercicio en la sesión; si no hay ninguna, con el de la rutina**
    (se descartaron "siempre el de la rutina" y vacío). **Vacío = sin peso** (`null`: peso corporal o sin anotar),
    como en la rutina: se guarda lo que manda el navegador y el servidor no rellena el planeado (se descartó, porque no
    distinguiría "con el peso de la rutina" de "no lo anoté")
  - **Borrar una rutina no borra sus sesiones**: `routineId` pasa a NULL (`ON DELETE SET NULL`) y la copia del
    nombre mantiene el historial. Borrar la cuenta sí las borra (`CASCADE`). Se descartaron `CASCADE` desde
    la rutina (se pierde el historial) y `RESTRICT` (no se podría borrar una rutina ya entrenada)
  - **`GET /training/workouts`** devuelve las 50 últimas del usuario (`ListWorkouts::LIMIT`), la más reciente
    primero por inicio y, a igual inicio, el id mayor. La página enseña las 5 últimas de esa rutina. Una
    página de historial completo queda para después
  - **La página** es `frontend/Training/Workout/workout.html#<routineId>`, con el id tras `#` como los enlaces
    de los correos (no llega al servidor del front); se abre con el enlace "Entrenar" de cada tarjeta de "Mis
    rutinas". Carga `GET /training/routines` y busca la rutina (no hay endpoint para una suelta); si no está,
    avisa y enlaza a "Mis rutinas"
- Reglas de `WorkoutPeriod` (propuestas por Claude en el plan y aprobadas con él): el fin después del inicio
  y 6 h como mucho; el fin no en el futuro, con 5 minutos de margen por relojes desajustados. Al leer de la
  base solo se aplican las dos primeras (una sesión vieja sigue valiendo)
- Decidido por Claude al escribirlo (revisable): **el inicio tiene que ser de los últimos 30 días**. Hacía
  falta un límite por abajo: sin él, una fecha como el año 1900 llegaba a MySQL, que la rechaza (`TIMESTAMP`
  va de 1970 a 2038) con un 500. 30 días deja guardar una sesión que se quedó sin red varios días. Formato
  exigido: el de `Date.prototype.toISOString()`, con segundos y `Z` (sin desfase); la fracción de segundo se
  descarta, porque se guarda al segundo. Las fechas imposibles (30 de febrero, 24:00) se rechazan
  comprobando que al volver a escribir la fecha sale lo mismo
- Decidido por Claude (revisable), al guardar las series (entrega 6, 2026-12-12):
  - posiciones de entrada y de serie **desde 0** en el JSON y en la base; la página muestra +1. `completedSets` es
    **obligatorio** (puede ser `[]`), como `unilateral`, porque front y API se despliegan juntos; dentro de cada
    casilla, `side` y `reps` pueden faltar (cuentan como `null`), como `weightKg` en las entradas de una rutina;
  - los tipos y rangos de las casillas se miran **antes de abrir la transacción**, como las fechas; que cuadren con
    la rutina, ya dentro, en `Workout::record()`. Un ejercicio de la rutina que no se puede cargar como del dueño
    (no debería: la clave foránea lo impide) es `CorruptedPersistedDataException` en el caso de uso; si quien llama
    a `Workout::record()` no le pasa todos los ejercicios, `LogicException` (error de programación);
  - `GET /training/workouts` trae las entradas de las 50 sesiones con dos consultas más (`IN`), no dos por sesión;
  - en `localStorage` las repeticiones se guardan **como texto, tal como se escribieron** (`reps: {"0-2-L": "10"}`),
    para que una recarga no pierda lo que todavía no vale; una sesión guardada sin `reps` sigue valiendo. Las que no
    valen (fuera de 1-100, con decimales) se pintan en rojo con `aria-invalid` y **no dejan terminar ni reintentar**:
    se avisa antes de pedir confirmación, así la sesión sigue en marcha. Vacío no es inválido. Límite conocido: en un
    `type="number"` el navegador entrega `""` si se teclean letras, así que eso cuenta como "sin repeticiones";
  - el aviso de `INVALID_INPUT` al guardar menciona que la rutina pudo cambiar mientras se entrenaba.
- Decidido por Claude (revisable), al guardar el peso de cada serie (entrega 7, 2026-12-12):
  - una migración nueva (`014`) en vez de cambiar la `013`, que ya estaba en un commit;
  - `weightKg` en cada casilla es un número JSON, `null` o puede faltar, y lo valida el mismo `Weight` que el de las
    rutinas (más de 0, hasta 1000 kg, 2 decimales), antes de abrir la transacción;
  - "la última serie que marcaste" es por orden de marcado, no por número de serie, y si esa serie se quedó sin peso
    la siguiente también sale vacía (copia lo que hiciste, no vuelve a la rutina); un unilateral cuenta los dos lados;
  - en `localStorage` el peso va como texto, igual que las repeticiones (`weights: {"0-2-L": "12.5"}`); una sesión
    guardada sin `weights` sigue valiendo. El que no vale (forma `\d+(\.\d{1,2})?`, más de 0 y hasta 1000) se pinta en
    rojo y no deja terminar ni reintentar;
  - historial: `10 × 60 kg` por serie, con coma decimal (`12,5 kg`); `— × 60 kg` si no hay repeticiones.
- Decidido por Claude (revisable), en el front de entrenar:
  - la sesión en curso (inicio, fin pendiente de guardar, descanso, series marcadas con sus repeticiones y su peso) va en `localStorage`,
    una clave por rutina (`workoutJKApp:<id>`), y se valida por estructura al leerla: si no vale, se
    descarta. No se borra al cerrar sesión: solo lleva fechas y posiciones de series, y otra cuenta no puede
    abrir esa rutina;
  - al pulsar "Terminar" el fin se fija y se guarda: si falla la red, el botón pasa a "Guardar de nuevo" y
    reintenta con el mismo fin. "Descartar sesión" aparece cuando hay algo que descartar (sesión iniciada o
    series marcadas);
  - los relojes se calculan con `Date.now()` menos la hora de inicio (el navegador frena los temporizadores
    en segundo plano) y se repintan cada 250 ms;
  - mientras la sesión corre se pide la Screen Wake Lock API para que el móvil no apague la pantalla; se pide
    otra vez al volver a la pestaña y se suelta al terminar o descartar. Sin ella, no pasa nada;
  - diseño mobile-first con el corte de 768px: en el móvil el cronómetro va arriba y se queda fijo
    (`position: sticky`) al bajar por la rutina; desde 768px, vista dividida (rutina a la izquierda,
    cronómetro a la derecha, también fijo)
- **Estadísticas y rachas** (entrega 8, decidido por el usuario el 2026-12-12):
  - **racha = semanas seguidas, de lunes a domingo, con al menos una sesión**; los días de descanso no la rompen. Se
    enseñan la actual y la mejor. Se descartaron los días seguidos (castiga el descanso);
  - **alcance**: un resumen (racha actual y mejor, sesiones en total y esta semana, media semanal, duración media y %
    de series hechas), el progreso de cada ejercicio (peso máximo y volumen por sesión, en tabla) y gráficas en SVG
    hechas a mano, sin librerías. Se hace en tres entregas: 8) el resumen y la racha, 9) el progreso por ejercicio, 10)
    las gráficas;
  - **la zona horaria la manda el navegador** en cada petición (`Intl…resolvedOptions().timeZone`) y el servidor la
    valida; no se guarda nada nuevo, y si la persona viaja las semanas se cuentan donde esté. Se descartaron guardarla
    en la cuenta y contar en UTC;
  - **una página nueva**, "Estadísticas", en el tercer enlace de `jk-navigation`.
- Decidido por Claude (revisable), en las estadísticas (entrega 8, 2026-12-12):
  - **`GET /training/stats?timeZone=America/Mexico_City`**: la zona va en la query porque un GET no lleva cuerpo. Es
    una excepción a "rutas fijas, sin parámetros en la URL", que va de no poner ids en la ruta; la zona no es un id ni
    un dato que haya que esconder del registro del servidor. Sin la zona, 400 `INCOMPLETE_PAYLOAD`; una que no vale
    (también vacía o como lista), 400 `INVALID_INPUT`. Se descartó una cabecera (menos visible);
  - **la zona vale si está en `DateTimeZone::listIdentifiers(ALL_WITH_BC)`, escrita exactamente así**: sin
    desfases (`+05:00`), abreviaturas, minúsculas ni espacios, que `DateTimeZone` sí acepta. Límite conocido: la
    lista depende de la base de zonas del equipo; aquí (PHP 8.3 con la del sistema) no están los alias viejos como
    `Asia/Calcutta`, que Chrome todavía da para la India. Por eso **el front, si recibe `INVALID_INPUT`, pide otra vez
    en UTC una sola vez y lo dice** en la página;
  - **se calcula en PHP cargando todas las sesiones** (`allByOwner()`, sin límite, mismo orden que el listado): unos
    cientos al año por persona. Se descartó sumar en SQL, que es más rápido pero deja la regla de las semanas por zona
    en consultas difíciles de probar. Solo lee: sin transacción;
  - **las semanas empiezan el lunes** (ISO 8601) y se numeran por días desde 1970, así la semana que cruza el año (la
    53 de 2026) es una sola y semanas seguidas dan números seguidos. Una sesión cuenta en la semana de su **inicio**;
  - **la racha actual no se rompe hasta que acaba la semana**: si esta todavía no tiene sesión, es la que llega hasta la
    pasada. Una sesión que, por el margen de 5 minutos de `WorkoutPeriod`, ya cae en la semana siguiente cuenta como de
    esta (en la racha y en "esta semana");
  - **media semanal = sesiones de las 4 últimas semanas completas ÷ 4** (sin la de ahora), aunque se empezara hace
    menos; sale exacta (de 0,25 en 0,25) y el front la escribe con coma;
  - **duración media de todas las sesiones**, redondeada al segundo; `null` sin sesiones. El front la pinta al minuto;
  - **% de series**: las casillas marcadas frente a las planeadas (cada lado de un unilateral cuenta,
    `WorkoutEntry::plannedSets()`), solo de las sesiones que guardaron sus series (las de antes de la `013` no tienen
    entradas y no cuentan en ninguna de las dos). El porcentaje lo calcula el front; sin series planeadas, un guion;
  - la página pinta tarjetas (racha actual con un aviso según haya entrenado o no esta semana, mejor racha, esta semana,
    media semanal, duración media, series hechas y total), un aviso con enlace a "Mis rutinas" si no hay sesiones y una
    nota con la zona usada. Un dato que no es un número válido sale como guion.
- **Progreso por ejercicio y gráficas** (entregas 9 y 10, decidido por el usuario el 2026-12-12): se agrupa **por
  `exerciseId`**, y las entradas de un ejercicio borrado (sin id) **por el nombre copiado**. Los ejercicios sin peso
  muestran **las repeticiones totales** (cada sesión lleva también las series hechas); la gráfica usa el peso máximo o,
  si ninguna sesión lo tiene, las repeticiones.
- Decidido por Claude o por los agentes del lote (revisable), en el progreso (2026-12-12):
  - **endpoint propio, `GET /training/exercise-progress`**, sin query: las fechas salen en UTC y el front las pinta en
    hora local, así que no hace falta la zona. Se descartó añadirlo a `/training/stats`. Contrato: `exercises: [{
    exerciseId|null, name, unilateral, sessions: [{workoutId, startedAt, setsDone, totalReps, maxWeightKg|null,
    volumeKg|null}]}]`;
  - **un punto por sesión** en la que se marcó alguna serie del ejercicio; si sale dos veces en la rutina, se suman en
    uno. Las sesiones de antes de la `013` no aportan nada y un ejercicio sin puntos no sale;
  - **nombre y unilateral del grupo**: los de su sesión más reciente **en la que se marcó alguna serie** (una posterior
    sin series marcadas no le cambia el nombre);
  - **orden**: ejercicios por nombre sin distinguir mayúsculas (a igual nombre, con id antes que borrados, y por último
    la clave del grupo); puntos de la sesión más vieja a la más nueva (por inicio y después por id);
  - **volumen** = suma de repeticiones × kg de las series que tienen las dos cosas, en centésimas (se pasa a kg al
    final), `null` si ninguna; **peso máximo** = el mayor de las series marcadas o `null`. Un unilateral suma los dos
    lados;
  - en la página: la sesión más nueva arriba en la tabla (`reverse()` de lo que manda el servidor, sin reordenar);
    marcas "por lado" y "borrado" (solo con `exerciseId === null`); la sección se queda oculta hasta tener datos; fecha
    `dd/mm/aaaa` en hora local armada a mano (sin `Intl`); si fallan estadísticas y progreso a la vez solo se ve el
    último aviso (`toast()` sustituye al anterior);
  - la gráfica: `viewBox` 320 × 160 y ancho fluido; X proporcional al tiempo; en el eje Y solo el mínimo y el máximo
    (una sola etiqueta si son iguales) y en el X la primera y la última fecha (`dd/mm`, o `dd/mm/aa` si cruzan de año);
    `role="img"` con `<title>` y `<desc>` (del primer valor al último), ids `jk-chart-N-…`; un `<title>` por punto como
    tooltip; con un solo punto, sin línea; sin puntos, no se pinta. Va en su propia tarjeta oscura, porque el color de
    la línea es el del fondo de la página. La tabla de debajo es su alternativa en texto.
- **Sesión en curso compartida** (entrega 11, decidido por el usuario el 2026-12-14): se puede empezar una rutina en un
  dispositivo y seguirla en otro, hasta pulsar "Terminar rutina":
  - **un agregado nuevo, `WorkoutInProgress`, con su tabla** (migración `015`): `Workout` sigue sin cambiar después de
    guardarse, y las estadísticas y el progreso no se enteran. Se descartaron guardar la sesión a medias en
    `training_workouts` con un estado y guardarla como un JSON suelto;
  - **una sola sesión en curso por usuario** (índice único en `ownerId`), aunque sean rutinas distintas;
  - **número de versión**: cada guardado manda la versión de la que parte y el servidor la sube; quien parte de una vieja
    recibe 409 `WORKOUT_CONFLICT` y no pisa nada. El dispositivo carga entonces lo del servidor y avisa. Se descartaron
    "el último que guarda gana" y mezclar las casillas de los dos;
  - **el id lo genera el navegador** (UUIDv7) al pulsar "Iniciar rutina", y al terminar pasa a ser el de la sesión
    guardada: un dispositivo que intenta seguir una sesión ya terminada recibe 409 `WORKOUT_FINISHED`, y terminar dos
    veces con el mismo id devuelve la sesión ya guardada en vez de duplicarla;
  - mientras unas repeticiones o un peso estén en rojo **no se sube nada** y se avisa "Sin sincronizar: corrige lo marcado
    en rojo"; **el descanso no se sincroniza** (se queda en `localStorage`). Las dos son de la 11b.
- Decidido por Claude (revisable), en la sesión en curso (2026-12-14, con el plan):
  - rutas `GET /training/workouts/in-progress` (`data.inProgress`, o `null`), `POST …/in-progress/save` (`{id, routineId,
    startedAt, version, completedSets}`, responde la sesión con su versión nueva) y `POST …/in-progress/discard` (`{id}`,
    idempotente: borra solo si la guardada tiene ese id). `POST /training/workouts/create` pide además `id` y acepta
    `version`;
  - `version` es un entero JSON o `null`, y puede faltar (cuenta como `null`, "nunca la subí"). Las versiones empiezan en 1;
    un guardado con una versión que no es la guardada, o con `null` cuando ya hay una, es 409 `WORKOUT_CONFLICT`. Terminar
    con `null` y sin sesión en curso de ese id guarda sin más (lo que manda hoy el front), y no toca la sesión en curso de
    otro id; terminar con una versión cuando ya no hay sesión en curso de ese id (se descartó) también es 409;
  - **`WORKOUT_CONFLICT` va sin `data`** y el front vuelve a pedir `GET …/in-progress`. El plan decía que llevaría la
    sesión en `data.inProgress`, pero `ExceptionContextInterface::context()` solo admite listas de textos. Se descartó
    cambiar esa interfaz (la usa también Auth) por un GET más;
  - la misma sesión con otra rutina es 400 `INVALID_INPUT`. El inicio sigue las reglas de `WorkoutPeriod` (`WorkoutStart`:
    no en el futuro con 5 minutos de margen, de los últimos 30 días); más de 6 h se puede seguir guardando, pero terminar
    da 400 por la duración. Los guardados siguientes conservan el primer inicio;
  - las casillas se guardan con su `exerciseId`, pero que cuadren con la rutina solo se comprueba al terminar (la rutina
    puede cambiar mientras se entrena); al guardar se miran sus tipos y rangos, que la posición quepa en una rutina (30
    entradas, 20 series) y que ninguna se repita;
  - un id que ya usa otra persona es 400 `INVALID_INPUT`: al guardar la sesión en curso, si es el de la suya en curso; al
    terminar, si es el de una sesión suya ya guardada (en cada tabla el id es la clave primaria de todas). Solo pasa con un
    cliente que no genera el id al azar. La rutina se busca antes, así que con la rutina de otro sale 404;
  - borrar la rutina borra su sesión en curso (`CASCADE`); el `exerciseId` de las casillas no tiene clave foránea;
  - en el front, una sesión empezada antes de que hubiera id, o con uno que no es un UUIDv7, recibe uno nuevo al cargar
    (se trata como nunca subida). `localStorage` sigue con una clave por rutina.
- Decidido por Claude (revisable), en la página de entrenar (entrega 11b, 2026-12-14):
  - **qué se sube**: el inicio y las series (marcas, repeticiones y peso), solo con la sesión en marcha (con id y sin
    terminar). Marcar series sin "Iniciar rutina" no se sube. Cada cambio espera **1,5 s** por si llegan más y sale una
    sola subida; nunca dos a la vez (lo cambiado mientras sube sale después). Sin red o con un 5xx se reintenta a los
    **30 s** y con el evento `online`; un 4xx espera al siguiente cambio;
  - en `localStorage` la sesión lleva además `version` (la última que dio el servidor, o `null`) y `dirty` (cambios sin
    subir). Una sesión sin ellas (de antes) vale igual: sin `version` y, si está empezada, pendiente de subir;
  - **el estado** va bajo los botones del cronómetro (`role="status"`): "Guardando en tu cuenta…", "Guardada en tu cuenta:
    puedes seguirla en otro dispositivo." y, como aviso, "Sin conexión: se guardará en tu cuenta cuando vuelva.", "Sin
    sincronizar: corrige lo marcado en rojo.", "Sin sincronizar: tienes otra sesión en curso." y "Sin sincronizar: el
    servidor no aceptó la sesión.". Sin sesión en marcha no se ve;
  - **se mira la cuenta** al abrir la página y al volver a la pestaña (`visibilitychange`). Manda la cuenta: una sesión de
    esta rutina con otro id o con otra versión se carga, aunque aquí hubiera cambios sin subir (se avisa); con el mismo id
    y la misma versión se suben los cambios pendientes; una que aquí ya se había subido y allí no está (o allí hay otra de
    otra rutina) se borra de aquí con el aviso "se terminó o se descartó en otro dispositivo". Lo que nunca se subió se
    sube. Una terminada aquí y pendiente de "Guardar de nuevo" no se toca al cargar: lo decide ese POST;
  - un 409 `WORKOUT_CONFLICT` al subir pide la sesión de la cuenta y hace lo mismo; un 409 `WORKOUT_FINISHED` borra la
    sesión de aquí, avisa y recarga las últimas sesiones; terminar con 409 `WORKOUT_CONFLICT` carga la de la cuenta, la deja
    otra vez en marcha y pide terminarla de nuevo. Terminar no espera a subir lo pendiente (va en el mismo POST), pero sí a
    la subida que ya va en camino, y manda la versión que dio esa;
  - **otra rutina en curso**: un aviso encima de la rutina con su nombre, cuándo empezó, un enlace a ella y "Descartar esa
    sesión" (pregunta antes). Mientras esté, esta se puede empezar pero no se sube; descartada, se sube;
  - **descartar** una sesión con id también la descarta en la cuenta. Sin red, una que nunca se subió se descarta solo
    aquí; una subida no (volvería a aparecer al abrir la página): se avisa y sigue en marcha.
- Decidido por Claude (revisable), en "Mis rutinas" (entrega 11c, 2026-12-14): aviso arriba con enlace "Continuarla" y
  "Continuar" en la tarjeta de esa rutina (las dos cosas: el aviso se ve al entrar aunque la lista sea larga); el nombre es
  el de la lista, no el que trae la sesión en curso; una sesión en curso de una rutina que no está en la lista, o una
  petición que falla, no pinta nada.
- **Lo ajeno sale como 404**, igual que lo que no existe: no se revela que un id es de otro (IDOR). El
  repositorio solo busca "el X de este dueño" (`findByIdAndOwner`), y `save()`/`delete()` no cambian ni
  tocan lo de otro dueño (defensa en profundidad, también en el fake). Se descartó 403
- **`OwnerId` propio** (sobre `UUIDv7`): el dominio de Training no importa nada de Auth. La infraestructura
  sí usa `CheckAuthMiddleware` de Auth. Se descartaron importar `UserId` y moverlo a Shared
- **Rutas fijas, sin parámetros en la URL**: el id va en el cuerpo de un POST (`/training/exercises/update`,
  `/delete`) y el listado es `GET /training/exercises`. El usuario lo cambió al revisar el plan, que proponía
  `/{id}` en la ruta. El `Router` no cambia. Única ruta con query: `GET /training/stats?timeZone=…` (ver "Decidido por
  Claude, en las estadísticas")
- Detalles propuestos por Claude en el plan y aprobados con él: nombre de 1 a 60 caracteres sin los
  espacios de los extremos y sin caracteres de control (ni U+2028/2029); notas de hasta 1000, con saltos de
  línea (`\r\n` se guarda como `\n`); enlace solo `https://` en minúsculas, con host, sin usuario ni
  contraseña y de hasta 500 caracteres; notas o enlace vacíos = ausentes. El id que manda el cliente mal
  escrito es 404, no 500 (`ExerciseId::isWellFormed()`, que no lanza). Listado completo por nombre, sin
  paginar, y sin endpoint para un ejercicio suelto (el listado trae todo)
- Decidido por Claude al escribirlo (revisable): **el nombre es único por usuario sin distinguir mayúsculas
  pero sí tildes**. Collation `utf8mb4_0900_as_ci` en la columna; el resto de tablas usa `utf8mb4_unicode_ci`,
  que ignora también las tildes. El fake compara con `mb_strtolower`. Diferencias conocidas entre los dos: el
  orden del listado con tildes (MySQL junta "É" con "E", el fake la pone tras la "z") y casos raros de
  Unicode como "ß"/"ss"; el contrato solo fija nombres sin tildes en el orden
- Decidido por Claude (revisable): el nombre repetido **lo detecta el índice único al guardar** (`save()`
  traduce el 1062 de `UQK_training_exercises_owner_name` a `ExerciseNameAlreadyExistsException`, sin
  encadenar la de PDO, que copia el nombre). No hay `existsWithName()` en el puerto: sin ventana entre
  mirar y escribir. Difiere de Auth, que mira antes (`VerifyEmailExist`) porque el registro público no debe
  revelar el email
- Decidido por Claude (revisable): la entidad no lleva fechas (`createdAt`/`updatedAt` las pone MySQL) ni
  `isOwnedBy()` (nadie la llamaría). Los cuatro casos de uso validan los datos antes de abrir la
  transacción; alta, cambio y borrado van en una transacción con `begin()` fuera del `try`
- El front de "Mis ejercicios" es una sola página: lista de tarjetas + formulario que sirve para alta y
  edición, y borrar con `confirm()`. El enlace se pinta solo si empieza por `https://` (el servidor ya lo
  garantiza; se repite en el front) con `target="_blank"` y `rel="noopener noreferrer"`. Decide por el
  `code`: `UNIQUE_EXCEPTION` va bajo el nombre; `NOT_FOUND` al editar (lo borró otra pestaña) avisa, vuelve
  al alta y recarga (2026-12-07)

### Infraestructura y operación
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
