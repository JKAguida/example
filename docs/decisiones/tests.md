# Tests

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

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
  antes de confirmar su propia transacción (2026-12-07). `AttemptLimiterTest` lanza doce procesos que empiezan a la misma hora: con máximo
  5 pasan exactamente 5, y contar y poner a cero a la vez no da deadlocks (2026-12-15)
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

