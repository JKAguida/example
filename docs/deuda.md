# Deuda técnica conocida (decidida, no olvidada)

Movido de CLAUDE.md el 2026-12-14, sin cambios. Cada punto es un riesgo aceptado a propósito, con su precio. Una deuda nueva que se acepte se anota aquí.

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
- **`TestDatabase` ejecuta las migraciones con `exec()`** (2026-12-15): si una lleva un `SELECT`, puede dejar filas sin leer y la siguiente
  falla con el error 2014, que nombra a la migración equivocada. Ninguna de las quince lleva uno. `Migrator::run()` ya lo resuelve; no se
  comparte a propósito, para que un fallo al aplicar no tumbe todos los tests. La salida, si pasa: recorrer los resultados también aquí
