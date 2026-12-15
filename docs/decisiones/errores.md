# Decisiones de diseño

Movido de CLAUDE.md el 2026-12-14, sin cambios. La tabla de errores sigue en CLAUDE.md; aquí, los principios que la sostienen.

### Manejo de errores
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
