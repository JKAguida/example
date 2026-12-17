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
  limitar las peticiones: desde el 2026-12-15, 10 registros por hora y por ip
- **Límite de intentos: la ip es `REMOTE_ADDR`** (2026-12-15). Detrás de un proxy inverso sería la del proxy y **todos los usuarios
  compartirían los contadores por ip**: 30 logins cada 15 minutos para todo el sitio. Ajustarlo antes de publicar. No se lee
  `X-Forwarded-For` porque el cliente puede inventarla; solo vale si la escribe un proxy de confianza. Una oficina con una sola ip
  comparte cupo por lo mismo, y los logins correctos también lo gastan
- **Límite de intentos: se puede dejar fuera a otra persona** (2026-12-15). Con unas 3 ip en una hora se gastan los 50 intentos de un
  email y su dueño recibe 429 aunque acierte; con 3 peticiones se gasta el cupo de correos de una dirección. Es el precio de frenar a
  quien ataca desde muchas ip. Dura como mucho una ventana
- **Límite de intentos: insistir gasta otros cupos** (2026-12-15). Los correos que rechaza el límite por dirección suman también en el de la
  ip, y un envío que falla porque el SMTP está caído cuenta igual. Cambiar la contraseña no borra el contador del login
- **Límite de intentos: una ip bloqueada sigue creando filas** en `attempt_counters`, una por cada email distinto que pruebe, porque email +
  ip se cuenta antes que la ip. Las borra `purge-expired-tokens`, así que conviene tener el cron puesto (2026-12-15)
- **Pedir enlaces a la vez para la misma cuenta puede dar 500** (encontrado el 2026-12-15, ya pasaba antes): si la cuenta no tiene token
  guardado, las transacciones que borran y guardan el token chocan (error 1213) en `PasswordRecovery` y
  `ResendConfirmationAccountToken`. Solo ocurre con emails que tienen cuenta, así que ese 500 la delata. El límite lo hace más raro
  (de 66 a 5 en 240 peticiones), pero no lo quita. Sin decidir
- **Reenviar confirmación con el servidor caído** (encontrado el 2026-12-15, ya pasaba antes): sale el aviso, pero el formulario no vuelve,
  porque la página lee `response.data` cuando es `null`; y ante un 500 no avisa. Sin decidir
- **Copia del perfil compartida, token por pestaña**: si dos personas usan el mismo navegador a la vez en
  dos pestañas, una puede ver el perfil de la otra mientras sus peticiones salen con su propio token. Se
  aceptó a cambio de no guardar el token en `localStorage`
- **Refresh simultáneo sin candado**: desde el 2026-12-07 las pestañas renuevan de una en una (Web Locks).
  Un navegador sin `navigator.locks`, o dos clientes que no comparten origen, siguen chocando con la
  rotación: la segunda petición **cierra todas las sesiones del usuario** (precio aceptado)

- **Navegador de mentira repetido en los tests del front**: cada `tests/frontend/*.test.mjs` monta el suyo
  (`FakeElement`, `open()`); `exercises.test.mjs`, `routines.test.mjs` y `workout.test.mjs` casi iguales, y desde el 2026-12-17 también
  `templates.test.mjs` y `week.test.mjs` (este añade `createElementNS`, `style` y `getBoundingClientRect`).
  Candidato a un módulo en `tests/frontend/support/`
- **Planning: si falla el listener al editar una plantilla, los días quedan atrasados** (spec 02, 2026-12-16). La petición responde 500 con
  la plantilla ya guardada y ningún día cambiado (todos o ninguno). Se arregla guardando otra vez la plantilla, pero la persona tiene que
  saberlo: el 500 no lo dice. Se descartaron la misma transacción, calcular al leer y un éxito con aviso
- **Planning: si falla el listener al borrar una plantilla, ya no se puede repetir** (spec 02, 2026-12-16). La plantilla ya no existe, así
  que sus actividades pendientes se quedan en los días futuros y hay que quitarlas a mano, una por una (la plantilla ya no aparece para
  "Quitar")
- **`toast--warning` no tiene estilo fuera de Planning** (encontrado el 2026-12-17, ya pasaba antes): `toast.js` añade la clase, pero
  `app.css` no la define, así que un aviso sale con el color de info. En Planning lo cubre `planning.css`. Arreglarlo en toda la app
  cambia los colores de las demás páginas: va en el spec que dé paleta a toda la app
- **El cliente HTTP conoce una ruta**: el caso especial de `/auth/me` en `fetchAPI` existe porque
  "no traes access token" y "tu enlace de verificación no vale" comparten `code`. La salida limpia es un
  `code` propio para "no autenticado" en el middleware
- **`TestDatabase` ejecuta las migraciones con `exec()`** (2026-12-15): si una lleva un `SELECT`, puede dejar filas sin leer y la siguiente
  falla con el error 2014, que nombra a la migración equivocada. Ninguna de las quince lleva uno. `Migrator::run()` ya lo resuelve; no se
  comparte a propósito, para que un fallo al aplicar no tumbe todos los tests. La salida, si pasa: recorrer los resultados también aquí
