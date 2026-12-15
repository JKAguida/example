# Decisiones de diseño

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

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

