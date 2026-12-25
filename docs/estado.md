# Estado y bitácora

Movido de CLAUDE.md el 2026-12-14, sin cambios (en CLAUDE.md queda un resumen). "Ver Decisiones → X" remite a `docs/decisiones/x.md`.
Lo hecho y probado de cada cambio nuevo se apunta aquí.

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

- Hecho el 2026-12-15, pospuesto por el usuario el 2026-12-07: **un comando `migrate` en `bin/cli.php`** (ver "Comando de
  migraciones", más abajo)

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

## Comando de migraciones (spec 01) — escrito el 2026-12-15

`migrate-status` y `migrate`, con `--baseline`, `--mark-applied` y `--mark-pending`. Alcance y criterios en
`specs/01-migrate-command.md`; cómo se usan, en `docs/migraciones.md`; las decisiones, en Decisiones → Infraestructura.

- **Tests** contra MySQL, en una base aparte (`<base de tests>_migrations`): listado, lectura del estado, baseline, aplicar y resolver. Uno
  aplica las quince reales en una base vacía y compara el esquema con el que crea `TestDatabase` ejecutando los archivos
- **Probado con el comando real**, en una copia del proyecto con bases desechables (borradas al terminar) y sin SMTP en el `.env`: el
  recorrido de `migrate` en una pseudoterminal (aceptar, Enter, saltar, arrepentirse del salto, Ctrl+D, las quince desde cero, una que
  falla a la mitad y las dos formas de resolverla), `echo y |`, y las opciones mal escritas
- **`create-admin`** tras mover el listener del correo: con un SMTP falso local con STARTTLS, crea la cuenta y manda el enlace
- **Bug encontrado al recorrerlo y arreglado**: una migración con un `SELECT` quedaba incompleta después de haber terminado
- **En la base de este equipo** solo se ejecutó `migrate-status`, que no escribe
- **Falta**: que el usuario ejecute aquí `migrate --baseline=015`; un correo real con `create-admin`; `bin/cli.php` sigue sin tests automáticos

---

## Límite de intentos — escrito el 2026-12-15

Login, registro, recuperar contraseña y reenviar confirmación. Reglas y números en `docs/decisiones/autorizacion.md`; riesgos aceptados en
`docs/deuda.md`. Tres entregas pedidas juntas: el limitador y el login; las tres rutas que mandan correo; el tiempo de espera en el front.

- **Tests**: dominio de los límites, contrato del limitador (MySQL y fake), los cuatro casos de uso y sus controllers, la limpieza y, en Node,
  las cuatro páginas con un 429. Doce procesos a la vez contra MySQL: con máximo 5 pasan exactamente 5
- **Probado por HTTP** en una copia con base desechable y sin correos, desde dos ip (`127.0.0.1` y `::1`): 5 contraseñas malas y la sexta, la
  buena, da 429; desde la otra ip se entra; un email sin cuenta da la misma secuencia; 20 a la vez → 5 con 401 y 15 con 429; el cupo de
  correos por ip es común a las tres rutas; los límites por email y por ip del login; la limpieza; el texto del front con un 429 real. 0
  respuestas 5xx y ningún email en el log
- **Bug encontrado al revisarlo y arreglado**: poner a cero un contador mientras otras peticiones contaban en él daba deadlocks
- **Bugs anteriores encontrados, sin decidir** (en `docs/deuda.md`): 500 al pedir varios enlaces a la vez para la misma cuenta; la página de
  reenviar se queda sin formulario con el servidor caído
- **Falta**: aplicar la `016` en este equipo (sin ella el login da 500); verlo en un navegador; un correo real; el límite de 50 por email solo
  se probó adelantando el contador, y el paso real de los 15 minutos, caducándolo a mano

---

## Planning (spec 02) — escrito del 2026-12-16 al 2026-12-17

Plantillas de día y "Mi semana", en la rama `spec-02-planning-week`, un commit por paso. Alcance y criterios en `specs/02-planning-week.md`;
lo decidido, en `docs/decisiones/planning.md`; lo que queda atrasado si falla un listener, en `docs/deuda.md`.

- **Tests**: dominio (value objects, `DayTemplate`, `PlannedDay` con cada regla de "Comportamiento", `PlanWeek`), los trece casos de uso con
  fakes y espías de transacción, los dos repositorios con un contrato que comparten el fake y MySQL, los once controllers, `PlanningRouter`,
  los dos listeners y, contra MySQL: dos conexiones a la vez sobre el mismo día, aplicar mientras otra conexión marca algo hecho, y propagar
  todo o nada cuando falla el segundo día. En Node: "Mis plantillas", la colocación de los bloques (`day-layout.js`), las fechas y el modelo
  de "Mi semana", y la página con el navegador de mentira (73 comprobaciones)
- **Mutaciones** en los pasos 9 a 14 (romper el código a propósito y ver que algún test falla): 13, 9, 11, 11, 25 y 11, todas detectadas al final.
  Las que sobrevivieron al principio llevaron a un test mejor: una semana en Samoa (el 2011-12-30 no existió) y una fecha en Tokio
- **Probado por HTTP** en una copia con base desechable: 401 sin sesión; 400 con fecha que falta, imposible o fuera de rango; la actividad
  del sábado de 23:00 a 07:00 aparece en `carriedOver` de la semana siguiente; otra cuenta no ve nada y recibe 404; 105 altas a la vez en un
  día dan 100 guardadas y 5 con 400; dos plantillas y sueltas en un día; volver a aplicar conserva lo hecho; 200 peticiones mezcladas a la
  vez sin errores; 40 carreras de marcar mientras se vuelve a aplicar, sin perder ninguna; editar y borrar una plantilla cambian hoy y lo
  que viene, no el pasado ni los días retocados; con una fila corrompida a propósito en un día futuro, editar da 500 con la plantilla
  guardada y ningún día cambiado, y al arreglarla y guardar otra vez se ponen al día; "hoy" según la zona (Ciudad de México y Kiritimati)
- **Probado en Chromium** (playwright-core con el Chromium del sistema, zona de México), a 1280px y a 375px: "Mis plantillas" con la paleta
  nueva; en "Mi semana", cruces, continuación de ayer, marcar, crear desde un hueco, editar la continuación (manda la fecha de ayer),
  borrar con confirmación, "‹", "›", "Hoy", el calendario del mes con Escape, el domingo con lo del sábado, todo solo con el teclado, y las
  plantillas del día (aplicar dos, retocar, volver a aplicar, quitar con algo hecho, recargar). Sin desbordamiento a 375px. En la consola,
  solo `favicon.ico` y el refresh del login sin sesión
- **Bugs encontrados al hacerlo y arreglados**: `UserTimeZone` daba 500 con "leapseconds"; borrar y reinsertar las filas hijas acababa en
  deadlock; estrenar un día con dos peticiones a la vez también; el texto de los bloques cortos pasaba bajo el icono de borrar; una semana
  que no contenía el día pedido se pintaba vacía
- **La spec cambió una vez**, a petición del usuario (2026-12-17): un día a la vez con tira de semana y "Ver mes", en vez de siete columnas
- **Falta**: aplicar la `016`, la `017` y la `018` en la base de este equipo (`mysqldump` antes); recorrerlo con una cuenta de verdad; ver
  con datos reales que la búsqueda de días de una plantilla usa su índice (con la tabla casi vacía, `EXPLAIN` eligió la clave primaria);
  que el usuario revise los criterios de aceptación y pase la spec a "Implementado" (hecho: la spec pasó a "Implementado" el 2026-12-17 y
  la rama se fusionó en `main`)

## Paleta para toda la app y un día legible (spec 04) — escrito el 2026-12-17

La paleta, los toasts y el bento de Planning en las trece páginas, y en "Mi semana" un alto mínimo, cascada en el móvil y el detalle de
cada actividad. Rama `spec-04-readable-day-and-app-palette`, un commit por paso (`131750b`, `bae6984`, `379f331`, `039b19d`, `ff2850e`,
`860b421` y el de esta documentación). Alcance y criterios en `specs/04-readable-day-and-app-palette.md`; lo decidido, en
`docs/decisiones/frontend.md` y `docs/decisiones/planning.md`.

- **Tests en Node**: `stack`, `cascade`, `pushedTop` y las columnas por alto mínimo en `day-layout` (37 comprobaciones); el detalle por su
  cuenta (`activity-detail`, 31) y desde la página (`week`, 95). Los de Auth y Training pasan sin cambiar lo que comprueban. Los 18
  archivos, en verde
- **Probado en Chromium** (playwright-core, zona de México, copia con base desechable), a 375px y a 1280px, con un script por paso que mide
  el contraste de cada texto, campo, botón sin texto y contorno de foco, el desbordamiento y los errores de consola:
  - Paso 1: Planning idéntico antes y después en estilos calculados y píxeles (20 estados); toasts reales de error, éxito y aviso con
    8.20, 8.30 y 7.79:1
  - Paso 2: las siete páginas de Auth (36 estados), con un error de cada formulario; Planning, 244 estados de hover y foco idénticos
  - Paso 3: las cuatro de Training (21 estados), entrenando una rutina en el móvil dos días distintos con el reloj adelantado, una sesión a
    medias con sus avisos y la gráfica (ejes 9.43:1, línea 5.49:1)
  - Paso 5: tres que se cruzan en cascada (0, 16 y 32px) con la más tardía encima; dos a la vez con la corta encima; una de diez minutos
    seguida de otra, legibles las dos (lado a lado a 1280, empujada a 375); a 1280 las columnas en la misma posición que antes
  - Paso 6: el detalle con hora, sin hora y de la continuación (marca con la fecha de ayer); hoja abajo a 375 y centrado a 1280; marcar
    deja el detalle abierto, persiste al recargar y el toast se ve encima del velo; editar, borrar con y sin confirmar, Escape, la X,
    tocar fuera (solo en el móvil) y todo con el teclado
- **Bugs encontrados al hacerlo y arreglados**: dos enlaces ilegibles en Training ("Continuarla" y "Descartar esa sesión", 1.09:1, ya
  pasaba); Estadísticas desbordaba a 375px (ya pasaba); "Añadir" crecía y reglas viejas del diálogo ganaban al bajar la especificidad; el
  toast quedaba detrás del velo del detalle; el foco se perdía al marcar con el teclado desde el detalle, y al cancelar el formulario
  tras marcar
- **La spec cambió al implementarla**, cada vez con la decisión del usuario: los botones Lavanda (criterio de contraste precisado), las
  que solo se tocan por el alto mínimo, los toasts como popover, cerrar tocando fuera en el móvil y la X
- **Visto y sin arreglar** (para otro spec): los placeholders tienen el mismo color que lo escrito; a 375px las losetas de Auth van de
  borde a borde; `--glass-bg` está en `app.css` y nadie lo usa; en las tarjetas compactas de "Mi semana" el aviso "Se cruza con…" queda
  tapado (se lee en el detalle)
- **Falta**: que el usuario verifique los criterios de aceptación, recorra "Mi semana" en un móvil de verdad y pase la spec a
  "Implementado"; probar en un navegador que no sea Chromium

## Despliegue en Apache — en curso desde el 2026-12-19

Lo decidido, en `docs/decisiones/infraestructura.md` y `docs/decisiones/frontend.md`. Sin commit: lo revisa el usuario.

- **Hecho (cambio 1)**: `frontend/shared/api.js` llama a `/api`; `router-dev.php` para desarrollo; los diez tests de Node que
  comprobaban `http://localhost:8000/...` comprueban `/api/...`. `deploy/virtualhost.conf` lo escribió el usuario y Claude lo revisó
- **Probado**: `composer test-frontend` (18 archivos) y `composer test` (2347 tests) en verde; PHPStan nivel 7 sobre `router-dev.php`.
  Con `php -S` y `curl`: una página del front y `shared/api.js` (como `text/javascript`); `/api/auth/me` sin token da 401 `TOKEN_INVALID`
  y el log enseña `/auth/me`, sin el prefijo; `/api/auth/login` incompleto da 400; `/api` y una ruta inexistente, 404 de la aplicación;
  `/../.env`, `/shared/..%2f..%2f.env` y `/router-dev.php` dan 404; `/auth/me` sin prefijo ya no llega a la API. La sintaxis del vhost
  pasó `apache2 -t` en una configuración aparte
- **Sin probar**: el recorrido en el navegador con el router nuevo (login, refresh, cookies bajo `/api`); el vhost con una petición real
  (que la `RewriteRule` entregue `PATH_INFO`, el certificado en el 8443, los permisos de `www-data`)
- **Falta (cambio 2)**: la copia en `/var/www/my_app`, su `.env` con `ORIGIN_ONE=https://192.168.1.85:8443`, lectura de `private.pem`
  para `www-data`, las migraciones `016` a `018` y activar el sitio. En el `.env` de desarrollo, `ORIGIN_ONE` pasa a
  `http://localhost:8000`
- **Visto de paso, sin tocar**: `/var/www/html/info.php` está expuesto y el vhost del puerto 80 tiene `Options Indexes`

## Series al entrenar rediseñadas — escrito el 2026-12-23

Lo decidido, en `docs/decisiones/training.md` (Ejercicios unilaterales y Entrenar una rutina). Sin commit: lo revisa el usuario.
Empezó como una etiqueta "reps"/"kg" sobre el borde de cada campo; al verla, tapaba el borde de la fila y el usuario pidió el
rediseño. La etiqueta ya no está en el código.

- **Hecho**: en `workout.js`, `setRow()` (antes `setCheckbox()`) pinta número, peso, repeticiones y casilla; `entryCard()` agrupa
  los unilaterales por lado con subtítulo (`setsOf()` no cambia: el orden de lo que se manda tampoco); `renderSetRows()` repinta
  los grises y el punto; `suggestedWeight()` y `suggestedReps()` sustituyen a `weightToRepeat()`; `previousSetsOf()` saca la vez
  anterior del historial que ya se pedía. `workout.css`: la fila, las pastillas, la casilla redonda, el punto y el subtítulo
- **Probado**: `composer test-frontend` (18 archivos) en verde, con casos nuevos en `workout.test.mjs`: orden agrupado y
  subtítulos, grises desde la rutina, desde la vez anterior (también con la rutina reordenada y por lado) y desde lo de hoy,
  copiar al marcar (un rango no), el punto y el historial que falla. La página real (`workout.js` sin tocar) en Brave headless
  con la API sustituida por una de mentira en el scratchpad, a 390 y 1280 px: grises, punto, marcar una serie (copió 80 kg y 6
  ×), anillo de foco y el rojo de unas repeticiones inválidas. Tras quitar el tope de ancho de las filas, otra vez a 1920 y 390 px
- **Sin probar**: con una cuenta de verdad contra la API (Claude no tiene credenciales), en un móvil real (el dedo, el teclado
  numérico, el ✓ dibujado con `appearance: none` en Safari) y entre dos dispositivos

## "Mis ejercicios" con buscador y botón flotante — escrito el 2026-12-23

Lo decidido, en `docs/decisiones/training.md` ("Mis ejercicios" con buscador, filas compactas y formulario plegado). Sin commit: lo
revisa el usuario. El botón de alta iba en una barra junto al buscador; a mitad del cambio el usuario pidió que fuera flotante.

- **Hecho**: `exercises.html` (botón flotante, buscador con contador, aviso de sin coincidencias, formulario oculto, "Cancelar" para
  alta y edición), `exercises.js` (la lista guardada en `exercises`, `renderList()` filtra con `comparable()`, `openNewForm()`,
  `showForm()` y `closeForm()`, filas con `<details>`) y `exercises.css` (el botón, el buscador, la fila y el hueco del footer)
- **Probado**: `composer test-frontend` (18 archivos) en verde, con casos nuevos en `exercises.test.mjs`: estructura de la fila,
  filtro sin mayúsculas ni acentos, contador, aviso de sin coincidencias como texto, abrir y cerrar con el botón y con "Cancelar",
  limpiar la búsqueda tras un alta y conservarla al editar, la lista vacía y la carga fallida, borrar el que se edita y el último. La
  página real con Playwright y la API sustituida (20 ejercicios de mentira) a 1280 y 390 px: buscar "BICEPS" (1 de 20), desplegar,
  editar desde un resultado (foco en el nombre, botón oculto), cancelar (foco en el botón) y el aviso de "xyz". En el móvil, la
  primera versión partía cada fila en dos líneas y el botón tapaba el footer: corregido y vuelto a mirar. Sin errores en consola
- **Sin probar**: con una cuenta de verdad contra la API (Claude no tiene credenciales) y en un móvil real

## El mismo diseño en "Mis rutinas" y "Mis plantillas" — escrito el 2026-12-23

Lo decidido, en `docs/decisiones/training.md` ("Mis rutinas" con el mismo diseño) y `docs/decisiones/planning.md`. Sin commit: lo revisa
el usuario. Al hacer el plan apareció que el cambio de "Mis ejercicios" (commit `9e92b29`) ya había descuadrado las tarjetas de estas dos
páginas, porque cargan `exercises.css`: este cambio lo arregla.

- **Hecho**: `frontend/shared/name-search.js` (`comparable()` y `searchByName()`, sacados de `exercises.js`, que ahora lo usa);
  `routines.{html,js,css}` (botón flotante, buscador, formulario plegado, fila con "Entrenar" y Editar/Borrar en el desplegable) y
  `templates.{html,js}` (lo mismo, con Editar/Borrar en la fila). En las tres, el foco al abrir el formulario va con `preventScroll`
- **Probado**: `composer test-frontend` (19 archivos) en verde: `name-search.test.mjs` nuevo y casos nuevos en `routines.test.mjs` y
  `templates.test.mjs` (estructura de la fila, filtro, contador, aviso, botón flotante, lista vacía, carga fallida, limpiar la búsqueda
  tras un alta y conservarla al editar, borrar la que se edita y la última; en rutinas, sin ejercicios y "Continuar" tras buscar). Las dos
  páginas con Playwright y la API sustituida, a 1280 y 390 px: buscar ("1 de 8", "2 de 6"), desplegar, editar desde la fila, el botón
  flotante y "Cancelar" (foco de vuelta al botón). Sin errores en consola
- **Arreglado después, con grid** (pedido por el usuario): desplegada, la fila dejaba el contenido en la columna del nombre, estrecho en el
  móvil. Ahora la fila es una rejilla en `exercises.css` (ver Decisiones → Training) y `routines.css` ajusta el ancho reservado. Visto con
  Playwright en las tres páginas a 390 y 1280 px, con nombres largos y dos filas desplegadas: lo desplegado mide todo el ancho de la fila
  (301 de 335 px en el móvil), ningún nombre pasa por debajo de los botones y el resumen es al menos igual de alto que ellos
- **Después, en el móvil, nombre y botones en filas distintas** (pedido por el usuario con una captura: Firefox al 130 % partía "Turno
  Mañana" letra a letra). `exercises.css` pasa a mobile-first: una columna por debajo de 768px y la rejilla desde ahí. Visto con
  Playwright en las tres páginas a 250, 390 y 1280 px: ningún nombre solapa los botones; debajo de ellos hasta 767px y al lado desde 768px
- **Sin probar**: con una cuenta de verdad contra la API (Claude no tiene credenciales) y en un móvil real

## Revisión de responsividad — 2026-12-23

Pedida por el usuario. Las 13 páginas con Playwright y la API sustituida, a 320, 390, 768, 1024 y 1440 px, midiendo desborde horizontal,
texto que se sale de su caja, zonas de toque de menos de 24px y letra de menos de 12px, más los estados abiertos a 320px (menú, formularios,
diálogos, "Ver mes"). Hallazgos, en el orden en que se arreglan (uno por cambio):

1. **Entrenar, desde 768px, con las tarjetas descuadradas**: comparten `.exercise` con las listas. **Arreglado**: la fila pasa a
   `.exercise--row` (ver Decisiones → Training). Visto a 390, 768 y 1280 px: tarjeta en columna, pastillas de 48px, "Izquierda" y
   "Derecha" encima de sus series; las tres listas siguen en rejilla y sin desborde. Tests: el modificador en las tres listas y su
   ausencia en las tarjetas de entrenar (19 archivos en verde)
2. **"Mi semana" se desplaza en horizontal por debajo de ~400px**: `.week` sin columnas y la tira de 7 días en `1fr` (no baja de
   346px). **Arreglado** en `week.css`: `minmax(0, 1fr)` en `.week`, `.week__side` (a 280px también se salía) y las 7 columnas de la
   tira, y los días sin relleno lateral. Visto a 280, 320, 360, 390, 768 y 1280 px, con "Ver mes" abierto y con el detalle de una
   actividad: sin desborde y con el día de la semana y el número dentro de cada botón (30px de ancho a 320px). El escritorio no cambia.
   Visto de paso, sin tocar: a 280px las actividades que se cruzan, en cascada, quedan tan estrechas que el título se parte ("Com/er")
3. **El formulario de rutinas se sale a 320px**: el `<fieldset>` no baja de su contenido. **Arreglado** en `routines.css`: `min-width: 0`
   en `.routines__entries-box`. Al probarlo con un ejercicio de nombre largo apareció una segunda causa, también a 390px: un `<select>`
   mide lo que su opción más larga; ahora el de ejercicio ocupa el ancho de su fila (`width: 100%`, `min-width: 0`) y el texto elegido se
   recorta dentro. Visto a 280, 320, 390, 768 y 1280 px con dos entradas, una con "Extensión de cuádriceps con máquina en banco
   inclinado": sin desborde y con el select dentro del fieldset. El `<fieldset>` del formulario de plantillas, con un título de
   actividad largo, no se sale en ningún ancho: no se tocó
4. **Entrenar a 320px corta el peso y las repeticiones** ("22.!", "10-1"). Medido de nuevo, cortaba también a 360px ("142,5") y del
   todo a 280px. **Arreglado** con la opción A del usuario (ver Decisiones → Training): compactar la fila por debajo de 390px. Medido con
   recarga real y una serie marcada con "142,5" escrito: a 320, 360, 375, 390 y 768px no se corta nada, con la letra a 17px y los campos
   a 44px de alto. A 280px "142,5" se corta por 3px. Visto de paso, sin tocar: a 280px la página se desborda 3px por el cronómetro
   ("0:00" grande junto a "Iniciar" pide ~248px y hay 225)
- Menores, sin decidir: enlaces sueltos y resúmenes de 18-22px de alto; texto de los ejes de la gráfica a 10px
- Bien en todos los anchos: Auth, perfil, estadísticas, ejercicios, plantillas, menú y diálogos

## Página de prueba de Babylon.js ("Juego (prueba)") — escrito el 2026-12-23

Pedido por el usuario: un enlace nuevo sobre un videojuego con Babylon.js. Las tres decisiones (explorar antes de hacer un juego, copia en el
repositorio, con sesión), en `docs/decisiones/frontend.md`. Sin commit: lo revisa el usuario.

- **Hecho**: `frontend/lib/babylon/` (`babylon.js` 9.40.0 con su `license.md` y `NOTICE.md`); `frontend/Games/Sandbox/`
  (`sandbox.{html,js,css}` y `scene.js`: suelo, un cubo que gira y una esfera, cámara que orbita con ratón, dedo o flechas, colores
  leídos de `app.css`); la entrada "Juego (prueba)" en `PATHS_NAVIGATION`
- **Probado**: el paquete de npm coincide con su `integrity` (sha512). La escena, con Playwright en una página aparte del scratchpad que
  solo carga `scene.js`: Babylon arranca con WebGL2 sin errores en consola, el cubo gira 1 rad/s a 60 fps y, al pasar de 925 a 375 px, el
  lienzo ajusta su resolución sin desborde horizontal. La página real con `router-dev.php`: los cuatro archivos y `babylon.js` salen con
  200 y su tipo, sin sesión el guard manda al login sin errores propios, y `jk-navigation` pinta el enlace nuevo (que responde 200).
  `composer test-frontend` (19 archivos) y PHPStan en verde
- **Sin probar**: la escena dentro de la página real con una sesión iniciada (en la base de este equipo falta la `016` y el login da 500;
  Claude no tiene cuenta), un móvil real con el gesto de dos dedos y un navegador sin WebGL (el aviso)
- **Sin tests de Node**: la página no tiene lógica propia que probar fuera del navegador (solo el guard, ya probado en `api-guard`)
- **Reemplazada el mismo día** por el valle de cristales (abajo): `Games/Sandbox/` se borró

## El valle de cristales, entrega 1: el bioma — escrito el 2026-12-23

Pedido por el usuario con una imagen de referencia. Las decisiones (cuatro entregas, librerías copiadas, Havok, la pícara de KayKit,
controles, la excepción de colores y el cielo propio), en `docs/decisiones/frontend.md`. Sin commit: lo revisa el usuario.

- **Hecho**: `frontend/lib/` con los materiales, el cargador de glTF 2 y Havok; los tipos `.wasm` y `.glb` en `router-dev.php` y
  `deploy/virtualhost.conf`; `frontend/Games/Valley/` (`valley.{html,js,css}`, los módulos puros `noise`, `river`, `terrain`, `layout` y
  las piezas de Babylon `world`, `palette`, `sky`, `terrain-mesh`, `water`, `spires`, `vegetation`) con una cámara provisional (WASD o
  flechas, E y Q, arrastrar) que no baja del suelo ni sale del mundo; "Juego" en el menú; `Games/Sandbox/` borrado
- **Probado**: `composer test-frontend` (21 archivos; nuevos `valley-terrain` y `valley-layout`, 50 comprobaciones: ruido en rango,
  continuo y periódico; río dentro del mundo y más ancho al sur; lecho bajo el agua y colinas sobre ella; sin saltos de más de 1 m en
  0,5 m; agujas separadas, a los dos lados y fuera del río; pinos y piedras fuera del agua, de las agujas y del punto de partida;
  determinismo) y PHPStan en verde. La escena, con Playwright en una página aparte del scratchpad que solo carga `world.js`, a 1280 × 720
  y 390 × 844: sin errores ni avisos en consola, 7 mallas (443 pinos y 70 piedras en dos), lista en unos 0,2-0,4 s, 60 fps en el equipo
  de pruebas, sin desborde horizontal. Con `router-dev.php`: los archivos nuevos salen con 200 y su tipo (`application/wasm` el de
  Havok), Havok compila su `.wasm` sin avisos, y sin sesión la página manda al login sin errores propios
- **Arreglado al probar**: un cañón de paredes verticales donde el río cruzaba las montañas del borde (las montañas se suman ahora
  después de tallar el río; lo detectó el test de continuidad), orillas demasiado empinadas, cristales saturados a blanco y el cielo de
  `SkyMaterial` (ver Decisiones)
- **Sin probar**: con una sesión iniciada en la página real (falta la `016`), en un móvil real (el agua es lo más caro) y el
  `virtualhost.conf` en un Apache (no hay uno aquí)

## El valle sin aspecto liso: texturas, sombras, postproceso y pasto — escrito el 2026-12-23

Pedido por el usuario ("el terreno y todo se ve muy liso"). Decisiones en `docs/decisiones/frontend.md`. Sin commit: lo revisa el usuario.

- **Hecho**: módulos puros `detail-textures.js`, `terrain-mix.js`, `grass.js` y `quality.js`; piezas de Babylon `textures.js`,
  `shadows.js`, `postprocess.js` y `grass-field.js` (con el plugin del viento); el terreno con `TerrainMaterial`, las agujas y las
  piedras con textura de roca, el agua con el `normalPixels` compartido; `periodY` en `noise.js`; el cielo entrega color lineal con
  postproceso
- **Probado**: `composer test-frontend` (23 archivos; nuevos `valley-textures`, 31 comprobaciones, y `valley-grass`, 22: texturas sin
  costura, gris medio, normales unitarias, pesos y orientación del mapa de mezcla, matas deterministas por celda, dentro de su celda y
  fuera del agua, de las laderas y de las agujas, celdas cercanas, ajustes del móvil) y PHPStan en verde. Con Playwright a 1280 × 720 y
  390 × 844: sin errores ni avisos en consola, unas 6150 matas en escritorio, 47 fps en el navegador de pruebas (sin tarjeta gráfica
  real; antes del pasto, 60), sombras largas de agujas y pinos vistas desde el aire, el viento compilado en el shader (`VALLEY_WIND`) y
  la orientación del mapa de mezcla con un mapa de prueba (mitad norte en arena negra)
- **Arreglado al probar**: texturas demasiado marcadas (rayas de cebra en la roca, alfombra en el pasto); el cielo lavado con
  postproceso (doble paso a gamma, ver Decisiones); ACES apagaba el atardecer (sin mapeo de tonos); pasto ralo (briznas más anchas, 7
  por mata, más por celda)
- **Sin probar**: el rendimiento en un móvil real (el agua, las sombras y el pasto juntos), el balanceo del viento a la vista (solo se
  comprobó que el shader lo lleva) y la página real con sesión (falta la `016`)
- **Visto, sin tocar**: el pasto del suelo se nota repetido cada 3 m cerca de la cámara cuando no hay matas encima (más allá de 32 m)

## Generador de modelos del valle — paso 1 de 4 (la base), escrito el 2026-12-23

Pedido por el usuario para acercar el valle a su imagen de referencia. Plan aprobado: 1 base, 2 rocas, 3 pinos, 4 primer
plano. Decisiones en `docs/decisiones/frontend.md`. Sin commit: lo revisa el usuario.

- **Hecho**: `tools/valley-assets/png.js` (codificador PNG con el zlib de Node), `glb.js` (escritor y lector de glTF binario:
  mallas, ranuras de material, texturas PNG con recorte) y `surface-nets.js` (volumen a malla, con normales del gradiente);
  `hash3`, `valueNoise3` y `fbm3` en `noise.js`. Todavía no genera nada para el juego ni hay `composer valley-assets`: llegan
  en el paso 2 con las rocas
- **Probado**: `tests/frontend/valley-assets.test.mjs` (34 comprobaciones: PNG leído de vuelta, ruido 3D, una esfera cerrada,
  sin agujeros, con topología de esfera y triángulos hacia fuera, el .glb y sus errores). Se comprobó que el test de
  orientación falla si se invierte el sentido de los triángulos. En el navegador, un .glb de muestra generado aparte (una roca
  de ruido de 5915 vértices, 234 KB, en 110 ms) se carga con el cargador glTF de `lib/`: nombres, ranuras, `extras`, colores
  por vértice y la textura recortada llegan a Babylon, sin errores en consola
- **Sin probar**: nada del juego cambia todavía

## Generador de modelos del valle — paso 2 de 4 (las rocas), escrito el 2026-12-23

- **Hecho**: en `tools/valley-assets/`, `sdf.js` (prismas, elipsoides, cortes, unión suave), `occlusion.js` (oclusión por vértice
  contra la roca y el suelo), `rocks.js` (recetas de agujas y piedras) y `generate.mjs` (`composer valley-assets`), que escribe
  `frontend/Games/Valley/assets/spires.glb` (2,3 MB) y `boulders.glb` (225 KB) en 7 s. En el juego, `glb-reader.js` y
  `rock-colors.js` (puros), `rock-models.js` (mallas, plugin de detalle en tres ejes, instancias); `spires.js` y `vegetation.js` usan
  los modelos; `world.js` pasa a ser asíncrono (descarga los dos .glb mientras arma el resto) y `valley.js` avisa si no llegan
- **Probado**: `tests/frontend/valley-rocks.test.mjs` (38 comprobaciones: piezas de esculpir, oclusión en un pozo y a cielo abierto,
  agujas deterministas con la cima sobre la roca y lo enterrado más ocluido, piedras de un metro con parte enterrada, el lector .glb,
  los colores con la paleta y los .glb del repositorio). `composer test-frontend` (25 archivos) y PHPStan en verde. La regeneración
  da los mismos bytes. `router-dev.php` sirve los .glb como `model/gltf-binary`. Con Playwright a 1280 × 720 y 390 × 844: sin errores
  ni avisos, 57 fps (escritorio) y 59 (móvil) en el navegador de pruebas, listo en menos de medio segundo; agujas de cerca al sol y a
  contraluz y una piedra en el río
- **Arreglado al probar**: las caras de dentro (sentido de los triángulos); los rectángulos negros del `TriPlanarMaterial` (plugin
  propio); agujas "derretidas" (menos erosión y más estrecha la unión de columnas); piedras con 4000 triángulos (bajadas a unos 1900)
- **Sin probar**: el rendimiento en un móvil real (unos 2,7 millones de triángulos por fotograma contando sombras, reflejo y brillo;
  las agujas son la mayor parte), y la página real con sesión (falta la `016`)
- **Visto, sin tocar**: de cerca, la textura de roca dibuja vetas sinuosas en las caras que miran arriba

## El cristal entre las rocas, con punta biselada y chispas dentro — escrito el 2026-12-23

Lo vio el usuario: los cristales estaban encima de la roca y en su imagen nacen entre ella. Decisiones en `docs/decisiones/frontend.md`.

- **Hecho**: receta de aguja en anillo con hueco y encaje (`rocks.js`, `extras.socket`); `crystals.js` nuevo (forma biselada, plugin
  de degradado y chispas, brillo y chispas de fuera, que salen de `spires.js`); `spires.js` coloca el cristal en el encaje. Las
  agujas a 0,5 m: 164 000 triángulos, 3,2 MB, 17 s de generación
- **Probado**: `valley-rocks.test.mjs` (42 comprobaciones; las de la cima pasan a ser del encaje: hueco vacío por encima de su suelo,
  roca debajo y alrededor en ocho direcciones). Se comprobó que el test del hueco falla si se quita el recorte. `composer
  test-frontend` (25 archivos) y PHPStan en verde. Con Playwright a 1280 × 720 y 390 × 844: sin errores ni avisos, 60 fps estables
  (una primera medida de 34 en el móvil era el arranque), el cristal entre columnas de cerca y de lejos, con chispas y degradado
- **Sin probar**: el rendimiento en un móvil real (el plugin de chispas hace seis lecturas por píxel del cristal) y la página real
  con sesión (falta la `016`)

## Generador del valle, paso 3: los pinos — escrito el 2026-12-23

Paso 3 del plan del generador, aprobado antes ("dale"). Decisiones en `docs/decisiones/frontend.md`.

- **Hecho**: `tools/valley-assets/pines.js` (pino con tronco, ramas y tarjetas; textura de agujas) y `pines.glb` (tres variantes,
  4 200 triángulos, 240 KB; las rocas regeneradas salen idénticas byte a byte). En el juego: `pines.js` (conos de lejos y pinos
  detallados de cerca, con instancias finas), `pine-lod.js`, `boulders.js`, `model-colors.js`, `quality.pineRadius`, imágenes en
  `glb-reader.js`. Se borran `vegetation.js` y `rock-colors.js`
- **Probado**: `valley-pines.test.mjs` (27 comprobaciones: textura, silueta de cono, sentido de los triángulos, coordenadas,
  reparto cerca/lejos, colores, imágenes en el lector y el `pines.glb` del repo). Se comprobó que el test del sentido falla si se
  invierten las ramas. `composer test-frontend` (26 archivos) y PHPStan en verde. Con Playwright a 1280 × 720: sin errores (solo el
  404 del favicon del arnés), 47 pinos detallados y 434 conos, de cerca se ven tronco, ramas y agujas recortadas. Con user agent de
  móvil a 390 × 844: 5 detallados, 476 conos, 60 fps
- **Arreglado al probar**: las ramas tenían los triángulos al revés; el fondo de las tarjetas salía negro (faltaba
  `useAlphaFromDiffuseTexture`)
- **Medido**: en esta vista los pinos detallados cuestan de un 10 a un 15 % del fotograma en el escritorio (45 contra 53 fps; y
  comparando con el último commit en el mismo momento, unos 22 contra 25). El equipo estaba más cargado que en el paso anterior, así
  que las cifras absolutas no se comparan con las de antes
- **Visto, sin tocar**: hacia los 70 m se nota el cambio de cono a pino (el cono, más liso y oscuro). Si molesta, se puede bajar el
  radio, aclarar los conos o fundir con tramado
- **Sin probar**: un móvil real y la página real con sesión (falta la `016`)

## Generador del valle, paso 4: flores y piedrecitas — escrito el 2026-12-23

Último paso del plan del generador ("dale", tras el commit de los pinos). Decisiones en `docs/decisiones/frontend.md`.

- **Hecho**: `tools/valley-assets/flowers.js` (tres especies), `pebbleRecipe` en `rocks.js` y `meadow.glb`. En el juego: `meadow.js`
  (reparto, puro), `meadow-field.js` (instancias finas con viento), `flowerColors` en `model-colors.js`, tres variables
  `--valle-flor*` en `valley.css` y `palette.js`, dos campos nuevos en `quality.js`. Las otras `.glb` regeneradas salen idénticas
- **Probado**: `valley-meadow.test.mjs` (42 comprobaciones: tamaño y partes de cada flor, colores, piedrecitas con un tono por canto,
  reparto determinista, flores fuera del agua y solo en sus manchas, piedrecitas juntas en la orilla, al pie de las agujas y nunca
  dentro, y el `meadow.glb` del repo). Se comprobó que el test de la orilla falla si se quita su peso. `composer test-frontend` (27
  archivos) y PHPStan en verde. Con Playwright a 1280 × 720: sin errores (solo el 404 del favicon del arnés), 278 matas y 359 grupos
  de piedras alrededor del punto de partida; de cerca se distinguen las tres especies y los cantos en la orilla. Con user agent de
  móvil a 390 × 844: 98 matas y 96 grupos, unos 55 fps; al mover la cámara la lista se rehace
- **Arreglado al probar**: las flores a tamaño real no se veían entre el pasto (cabezas al doble y tallos más claros)
- **Medido**: suman unos 330 000 triángulos activos en la vista inicial (casi todo, las piedrecitas de la orilla). Apagarlas no
  cambió los fps en esta máquina (55 y 55); las medidas contra el último commit salieron muy ruidosas (27 y 45 fps en dos tomas del
  mismo código) y no sirven para comparar
- **Sin probar**: un móvil real y la página real con sesión (falta la `016`)

## Atmósfera del valle, entrega 1: nubes altas y estrellas — escrita el 2026-12-23

Plan de cuatro entregas aprobado con la elección de cómo hacer la bruma (reemplazar la niebla de Babylon). Decisiones en
`docs/decisiones/frontend.md`, sección "Atmósfera del valle".

- **Hecho**: en `sky.js`, velos altos, borde plateado de las nubes con el sol detrás y estrellas que titilan; `--valle-estrella` en
  `valley.css` y `palette.js`
- **Probado**: con Playwright a 1280 × 720, sin errores de consola. Mirando al lado contrario del sol se ven las estrellas en el
  violeta y los velos estirados; hacia el sol, los velos se encienden. Una primera versión dejaba las estrellas casi invisibles y los
  velos como una bruma: se subió la densidad y el brillo de las estrellas y se estiraron los velos. `composer test-frontend` y PHPStan
  en verde (el shader no tiene tests en Node)
- **Sin probar**: un móvil real (son unas cuantas lecturas de ruido más por píxel del cielo) y la página real con sesión

## Atmósfera del valle, entrega 2: bruma por capas y sombras de nubes — escrita el 2026-12-23

Con el enfoque que eligió el usuario (reemplazar la niebla de Babylon). Decisiones en `docs/decisiones/frontend.md`.

- **Hecho**: `atmosphere.js` (fragmentos de niebla propios, tiempo en `scene.fogStart`); la niebla sale de `sky.js` y `world.js` la
  instala tras el cielo
- **Probado**: `valley-atmosphere.test.mjs` (13 comprobaciones: conserva la declaración de Babylon, sin uniforms nuevos, colores y
  sol en el texto, estiramiento limitado, y que la copia de Babylon tenga los fragmentos). Se comprobó que el test del estiramiento
  falla con el del sol real. `composer test-frontend` (28 archivos) y PHPStan en verde. Con Playwright: todos los materiales compilan
  con el fragmento nuevo (se leyó el código compilado del terreno) y sin errores ni avisos; la bruma se espesa en el fondo del valle y
  se calienta hacia el sol. Las nubes se mueven: dos capturas con 300 s de diferencia cambian hasta 23 niveles de brillo por zona.
  Con user agent de móvil, unos 50 fps
- **Arreglado al probar**: con el sol real las sombras de nube salían como rayas en las laderas; y eran casi imperceptibles (más
  cobertura y más oscuras)
- **Visto, sin tocar**: a la altura de los ojos las sombras de nube se notan poco (manchas de 130 m: se ven pocas a la vez); de
  espaldas al sol la pared del valle tapa el paisaje lejano, así que el tono rosa violáceo de la bruma apenas se ve
- **Sin probar**: un móvil real y la página real con sesión

## Atmósfera del valle, entrega 3: rayos de luz — escrita el 2026-12-23

Con el enfoque que eligió el usuario (desenfoque radial propio). Decisiones en `docs/decisiones/frontend.md`.

- **Hecho**: `godrays.js` (postproceso tras el pipeline, `sunVisibility` pura), `quality.godRaySamples`, llamada en `world.js`
- **Probado**: 6 comprobaciones nuevas en `valley-atmosphere.test.mjs` (cuánto se ve el sol según dónde cae, pasos según la calidad
  y que todo número del shader sea decimal; se comprobó que esta última falla con el error que salió en el navegador) y una en
  `valley-grass.test.mjs`. `composer test-frontend` (28 archivos) y PHPStan en verde. Con Playwright: el postproceso queda el último
  (tras imageProcessing y grano), compila sin errores, el sol cae donde debe en la pantalla. Con la cámara quieta, apagar y encender
  los rayos no cambia los fps (41 y 41, dos veces cada uno); con user agent de móvil, 60 fps
- **Arreglado al probar**: `1 / 48.0` no compilaba (GLSL no mezcla enteros y decimales: con `reach = 1.0` JavaScript escribía "1");
  y a la intensidad de partida no se notaban. Se probó a 30, 5, 2,5 y 1,6 veces escalando el color en vivo
- **Visto, sin tocar**: mirando de frente al sol, el cristal que tiene delante se deslumbra; más resplandor que haces definidos
- **Sin probar**: un móvil real y la página real con sesión

## Atmósfera del valle, entrega 4: gradación de color — escrita el 2026-12-23

Cierra la atmósfera. Decisiones en `docs/decisiones/frontend.md`.

- **Hecho**: `ColorCurves` en `postprocess.js` (sombras al violeta del cielo alto, luces al ámbar del sol, `COLOR_GRADING` y
  `hueDegrees` puros)
- **Probado**: 5 comprobaciones nuevas en `valley-atmosphere.test.mjs` (tonos de los primarios, la vuelta por 360, el gris, y que
  la paleta dé un violeta y un ámbar; se comprobó que la de la vuelta falla si se quita el `% 360`). `composer test-frontend` (28
  archivos) y PHPStan en verde. Con Playwright, cámara quieta y la misma página: las curvas se aplican con los tonos de la paleta
  (251,6° y 30,3°), sin errores en la consola; se midió el color medio de seis zonas con 35/20, 100/100, 60/45 y 50/45 con exposición
  40; apagarlas y encenderlas no cambia los fps (54 y 54, dos veces cada uno, con user agent de móvil)
- **Sin probar**: un móvil real y la página real con sesión

## Cristales sin luz propia — 2026-12-23

Lo vio el usuario: el halo de los cristales cruzaba rocas y pinos. Decisiones en `docs/decisiones/frontend.md`.

- **Hecho**: fuera el `GlowLayer`, la emisión y su pulso en `crystals.js`
- **Probado**: con Playwright, ninguna capa de efectos en la escena, emisión en 0, sin errores; en la vista inicial el pino de la
  derecha tapa al cristal sin halo encima; 41 fps (como antes). `composer test-frontend` y PHPStan en verde (no había tests del brillo)
- **Sin probar**: el punto exacto de la captura del usuario (pinos delante de un cristal de cerca) y un móvil real

## El cristal, un modelo generado — 2026-12-23

Pedido por el usuario con una imagen de referencia (la punta se veía empalmada). Decisiones en `docs/decisiones/frontend.md`.

- **Hecho**: `tools/valley-assets/crystals.js` y `crystals.glb` (tres variantes, una malla cerrada cada una); `crystals.js` del
  juego lo carga con instancias finas, con degradado y motitas de arcoíris en el shader; seis colores nuevos en `valley.css`.
  Las otras cuatro .glb salen idénticas byte a byte al regenerar
- **Probado**: `valley-crystals.test.mjs`, 34 comprobaciones (cerrada, hacia fuera, normales, esbelta, punta fuera del eje,
  estrías, datos, determinista y el .glb subido igual al que genera el código). Mutaciones: una tapa interior deja 24 aristas
  mal; una punta centrada y un archivo sin regenerar también fallan. `composer test-frontend` (29 archivos) y PHPStan en verde.
  Con Playwright: tres variantes con dos copias cada una, sin errores; de cerca, la punta sin bandas, las estrías y las motitas
  de cuatro colores; 43 fps en escritorio y 60 con user agent de móvil
- **Arreglado al probar**: con el sol detrás salía casi negro (se sumó la luz que lo atraviesa); la cara al sol se quemaba a
  blanco (el tinte se normalizaba); las motitas salían blancas (ahora se mezclan) y dejaban medias lunas oscuras (titileo negativo)
- **Visto, sin tocar**: el cristal con la cara en sombra (sol a un lado) queda azul pizarra apagado, por no tener luz propia
- **Sin probar**: un móvil real y la página real con sesión

## El valle, entrega 2: la pícara en tercera persona — escrita el 2026-12-25

Plan aprobado por el usuario, con siete decisiones. Decisiones en `docs/decisiones/frontend.md` ("La pícara en tercera persona").

- **Hecho**: `player-input.js`, `player-anim.js` y `colliders.js` (puros), `physics.js` (Havok, el terreno, las agujas, las
  piedras, los troncos y las paredes del borde), `player.js` (controlador de personaje, modelo y animaciones) y
  `follow-camera.js` (cámara en tercera persona que no atraviesa nada). Se quita la cámara provisional. `spires.js` y
  `boulders.js` devuelven también dónde va cada copia para la física. `valley.html` carga el cargador de glTF y Havok, y
  explica los controles nuevos. `assets/Rogue_Hooded.glb` (3,6 MB, igual al del repositorio de KayKit por SHA-256) con su
  licencia
- **Probado**: `valley-player.test.mjs`, 56 comprobaciones (teclas, velocidad según la cámara, el río, el giro, los estados de
  la animación y el fundido, troncos y paredes, órbita, distancia y suelo de la cámara). Mutaciones: invertir la derecha de la
  cámara o el lado de la cámara hace fallar 3 cada una. `composer test-frontend` (30 archivos) y PHPStan en verde. Con
  Playwright, en la página del scratchpad: sin errores en la consola; anda a 2 m/s y corre a 5,4; el salto sube 0,85-1 m; para
  contra una aguja (a 5,6 m de su centro), una piedra y un tronco, y pegada a la roca queda quieta; cruza el río a 1 m/s en lo
  hondo y no corre dentro; la ladera de 46° la frena a 39° y al soltar queda quieta; la pared del borde la para; la cámara se
  acerca a 0,76 m si la tapa una aguja y vuelve a 5 m, y no baja del suelo (0,36 m como mínimo, con la ladera detrás); quieta
  en una ladera no se desliza. 43-60 fps en escritorio y 60 con user agent de móvil; lista en 1,7-1,9 s; armar la física,
  unos 0,6 s (0,44 las agujas). Con `router-dev.php`: el .glb, el .wasm y los scripts salen con 200 y su tipo, y sin sesión la
  página manda al login sin errores propios
- **Arreglado al probar**: el salto no despegaba (el suelo no cuenta 0,15 s al saltar); con 45° trepaba las montañas a tirones
  (40°); empujando contra una ladera salía la pose del salto (resbalar cuenta como suelo para la animación); pegada a una roca
  andaba en el sitio (la animación sigue la velocidad real)
- **Visto, sin tocar**: al aterrizar en una ladera se ve un instante la animación de andar; empujando contra una ladera
  demasiado empinada anda en el sitio (sube y resbala un poco); de cerca, con la cámara pegada, la capucha ocupa media pantalla
- **Sin probar**: con una sesión iniciada en la página real (falta la `016`), en un móvil real (el tiempo de armar la física
  allí) y a mano con un ratón y un teclado de verdad. Con Playwright, el ratón y el teclado se simularon: arrastrar 200 px gira la
  cámara unos 78°, la rueda la lleva a 12 m y a 2,5 m y se queda ahí, tras arrastrar el lienzo tiene el foco y W va hacia donde
  mira la cámara

## El valle, entrega 3: la primera persona — escrita el 2026-12-25

Plan aprobado por el usuario, con cuatro decisiones. Decisiones en `docs/decisiones/frontend.md` ("La primera persona").

- **Hecho**: `follow-camera.js` con las dos vistas (los ojos, los límites de cada vista, la capa de la pícara y cómo se entra
  en cada una, con sus cuentas puras); `player.js` mira hacia la cámara en primera persona y va en su capa; `view-toggle.js`
  (tecla V y botón); `valley.js` lo engancha; `valley.html` lleva el botón y la ayuda nueva; `valley.css`, el estilo del botón
- **Probado**: `valley-player.test.mjs`, ahora 75 comprobaciones (19 nuevas: la cámara queda en los ojos con cualquier giro y
  mira hacia donde miraba, se mira al cielo y a los pies, la inclinación al entrar y al volver, la capa no se pisa con las
  demás, V, y el interruptor con un DOM de mentira: aparece, se enciende y se apaga con la vista, devuelve el foco al lienzo y
  mantener V no lo hace parpadear). Mutaciones: invertir el signo de `firstPersonTarget` hace fallar 5; quitar la vuelta del
  foco, 1. `composer test-frontend` (30 archivos) y PHPStan en verde. Con Playwright, en la página del scratchpad (con el botón
  y `view-toggle.js`): V y el botón cambian de vista y el botón sigue el estado; en primera persona la cámara queda a 1,6 m sobre
  los pies y sin desplazarse en horizontal, la capa de la pícara queda fuera, la rueda no hace nada, se mira del suelo al cielo
  arrastrando, D la lleva a la derecha sin girarla; al volver a tercera recupera la distancia (9,9 m tras alejarla); la sombra
  sigue en primera persona (comparando capturas con y sin la pícara entre las que proyectan sombra); pegada a una aguja, la roca
  queda a 1,1 m de los ojos, sin atravesarla; sin errores en la consola; 44-45 fps en escritorio y 60 con user agent de móvil;
  el botón mide 142 × 44 px
- **Arreglado al probar**: al entrar en primera persona la vista se quedaba mirando el suelo (sube hasta unos 7° bajo el
  horizonte); el botón medía 35 px de alto (ahora 44)
- **Visto, sin tocar**: el reflejo de la pícara en el agua sigue en primera persona según el código, pero mirando al agua apenas
  se distingue en la captura; al volver a tercera tras mirar al cielo, la cámara queda baja (en su límite)
- **Sin probar**: la página real con sesión (falta la `016`), un móvil real y a mano con un ratón y un teclado de verdad

## El valle, entrega 4: el táctil — escrita el 2026-12-25

Plan aprobado por el usuario, con cinco decisiones. Decisiones en `docs/decisiones/frontend.md` ("El táctil").

- **Hecho**: `touch-stick.js` (puro: empuje del joystick y dónde se dibuja), `touch-controls.js` (joystick y botón de saltar,
  solo en móviles), `fullscreen.js` (botón de pantalla completa); `player-input.js` acepta el empuje con su intensidad;
  `player.js` recibe el joystick y el salto (`setStick`, `jump`); `follow-camera.js`, otra sensibilidad con el dedo;
  `valley.html`, `valley.css` y `valley.js`, las piezas, su estilo y su enganche. Con eso el valle tiene sus cuatro entregas
- **Probado**: `valley-player.test.mjs`, ahora 104 comprobaciones (29 nuevas: zona muerta, tope en el borde, dirección y
  empuje intermedio del joystick; andar más despacio con poco empuje, correr a fondo salvo en el río, las teclas mandan; los
  controles con un DOM de mentira: se centra en el pulgar, un segundo dedo no lo cambia, soltar y cancelar paran, saltar al
  bajar el dedo sin repetir con el clic y con el clic de teclado; la pantalla completa: aparece donde se permite, entra, sale,
  cambia el texto y ajusta el motor, y no aparece donde no se permite). Mutaciones: invertir el eje vertical del joystick hace
  fallar 4; no correr a fondo, 1. `composer test-frontend` (30 archivos) y PHPStan en verde. Con Playwright, en las páginas del
  scratchpad (con el escenario de `valley.html` y el mismo enganche que `valley.js`), con toques simulados (PointerEvent de tipo
  touch) y user agent de móvil a 390 × 844: salen el joystick (la mitad izquierda) y el botón de saltar (64 × 64); medio empuje
  anda (unos 1,4 m/s) y a fondo corre; al soltar queda quieta; el botón salta 0,95 m; arrastrar en la mitad izquierda no gira la
  cámara; el joystick y un dedo mirando a la vez giran sin cambiar la distancia; el pellizco en la mitad derecha acerca (de 5 a
  3,6 m); media pantalla gira unos 86°; los tres botones reciben el toque; la pantalla completa entra y sale y el motor pasa a
  390 × 844 y vuelve; 60 fps. En escritorio no salen los controles táctiles, el teclado sigue andando y el ratón conserva su
  sensibilidad. Sin errores en la consola
- **Arreglado al probar**: `setPointerCapture` lanzaba un error con los toques simulados (se quitó: con el dedo no hace falta);
  con el dedo se giraba poco (otra sensibilidad); la zona del joystick tapaba los botones de arriba en el móvil (`z-index`)
- **Visto, sin tocar**: en vertical, con el campo de visión estrecho, la pícara ocupa bastante pantalla; el pellizco simulado
  solo funcionó con un fotograma entre los dos dedos (como pasa con dedos de verdad)
- **Sin probar**: un móvil real (cómo se siente con el pulgar, la sensibilidad, el pellizco y la pantalla completa de verdad),
  la página real con sesión (falta la `016`) y el iPhone (donde el botón de pantalla completa no debería salir)

---

## Excepciones al modo de trabajo

La regla general ("se trabaja en `main`, sin worktrees; Claude no hace commits") está en CLAUDE.md. Excepciones puntuales que pidió el usuario:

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
- Excepción del 2026-12-15, pedida por el usuario con `/spec-impl`: el spec 01 se implementó en la rama `spec-01-migrate-command`
  (`AutoCreateBranch: true` en `specs/.spec-config.yml`), sin worktree y con una pausa por paso. Los commits los hizo el usuario.
  Tampoco cambia la regla general
- Excepción del 2026-12-16 al 2026-12-17, pedida por el usuario con `/spec-impl` para el spec 02: rama `spec-02-planning-week`, sin
  worktree, una pausa por paso. Algunos commits los hizo el usuario y el resto Claude, cada uno cuando el usuario lo pidió ("haz el
  commit", "continua", "procede"), solo con los archivos del paso. El cambio de la spec lo aplicó Claude a petición del usuario ("Tú"), en
  un commit aparte. Sin push. Tampoco cambia la regla general
- Excepción del 2026-12-17, pedida por el usuario con `/spec-impl` para el spec 04: rama `spec-04-readable-day-and-app-palette`, sin
  worktree, una pausa por paso. Los commits de los pasos los hizo Claude cuando el usuario lo aprobó ("Dale", "continua", "si"), solo con
  los archivos del paso. Sin push. Tampoco cambia la regla general
- Excepción del 2026-12-15, pedida por el usuario con `/batch` ("Haz las tres entregas") para el límite de intentos: rama
  `feat/limite-intentos` en el worktree `.trees/limite-intentos`, con la base común escrita primero, y cinco agentes en sus worktrees con
  commit, push y PR contra esa rama (#18 a #22). Claude los fusionó ahí, con el plan aprobado, y abrió un solo PR a `main`, que fusiona el
  usuario. Tampoco cambia la regla general
- Excepción del 2026-12-24, pedida por el usuario ("Make commit and push") para los cristales del valle (sin luz propia y el modelo
  generado), escritos en `main` sin worktree: un commit de Claude con esos archivos y `git push origin main`. Tampoco cambia la regla
  general
- Excepción del 2026-12-25, pedida por el usuario ("Ya está el commit y push?", y "Si" a hacerlo) para las entregas 2, 3 y 4 de la
  pícara del valle (tercera persona con Havok, primera persona y táctil), escritas en `main` sin worktree: un solo commit de Claude con
  esos archivos (comparten varios) y `git push origin main`. Tampoco cambia la regla general
