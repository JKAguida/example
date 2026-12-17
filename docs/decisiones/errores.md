# Manejo de errores

Movido de CLAUDE.md el 2026-12-14, sin cambios. La tabla de errores llegó después, el mismo día, también sin cambios.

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
| demasiados intentos (login, registro, recuperar contraseña, reenviar confirmación) | 429 | TOO_MANY_ATTEMPTS (+ segundos de espera en `data.retryAfterSeconds`) |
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
| plantilla que no existe, ajena o con el id mal escrito (Planning) | 404 | NOT_FOUND (colapsados, como las rutinas) |
| actividad que no está en ese día del usuario, o con el id mal escrito (Planning) | 404 | NOT_FOUND |
| nombre de plantilla que el usuario ya usa (Planning) | 409 | UNIQUE_EXCEPTION |
| valor que no cumple las reglas, zona horaria desconocida o más de 100 actividades en un día (Planning) | 400 | INVALID_INPUT |
| `id` de actividad que no es de la plantilla que se edita (Planning) | 400 | INVALID_INPUT |
| no autorizado | 403 | NOT_AUTHORIZED |
| dato corrupto / config / inesperado | 500 | CORRUPTED_DATA / BAD_CONFIGURATION / SERVER_ERROR (msg genérico + log) |

El mapa vive en `HandlerExceptions::$code_map` y se consulta por **clase exacta** (`$exception::class`):
una subclase no hereda la entrada de su padre, y toda excepción que no esté en el mapa sale como
500 `SERVER_ERROR`. Planning añadió tres (2026-12-16, spec 02): `DayTemplateNotFoundException`,
`PlannedActivityNotFoundException` y `DayTemplateNameAlreadyExistsException`. En Planning, los datos y las fechas se validan
antes que los ids: con las dos cosas mal, sale el 400.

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
  no el handler. Admite listas de textos y, desde el 2026-12-15, números: los segundos de `TooManyAttemptsException`. Van en `data` y
  no en la cabecera `Retry-After` porque `Response` no sabe mandar cabeceras y el front ya lee el cuerpo
- Los adaptadores traducen las excepciones de sus librerías (`JWTVerify` no deja escapar Firebase)
