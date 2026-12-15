# Decisiones de diseño

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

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

