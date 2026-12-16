# Autorización

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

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

## Límite de intentos (decidido por el usuario el 2026-12-15: contar por email + ip, por ip y por email)

| Qué se cuenta | Máximo | Ventana |
|---|---|---|
| Login: email + ip | 5 | 15 min |
| Login: ip | 30 | 15 min |
| Login: email, desde cualquier ip | 50 | 1 h |
| Registro, recuperar contraseña y reenviar confirmación: ip (un contador para las tres) | 10 | 1 h |
| Registro / recuperar / reenviar: dirección (un contador por ruta) | 3 | 30 min, lo que vive un enlace |

Los números están en `AuthAttemptLimits` (Application de Auth). Quien cuenta es el puerto `AttemptLimiterInterface`
(`Shared/Application/Port`), y lo llaman los casos de uso `Login`, `RegisterUser`, `PasswordRecovery` y
`ResendConfirmationAccountToken`. No es un middleware porque un middleware no sabe si el login acertó.

- **Se cuenta antes de buscar la cuenta y de mirar la contraseña**, y fuera de la transacción. Así el 429 no dice qué emails tienen
  cuenta, dos peticiones a la vez no se cuelan y un rollback no deshace la cuenta. Lo mal escrito (400) no cuenta
- **El orden importa**: el limitador se para en el primer límite superado y los de detrás no cuentan ese intento. En el login va
  email + ip → ip → email: si una ip ya bloqueada sumara en el contador del email, ella sola dejaría fuera al dueño. En los correos va
  ip → dirección: si no, una ip bloqueada seguiría gastando el cupo de direcciones ajenas
- **Con el límite superado se rechaza también la contraseña correcta.** Acertarla borra solo el contador de email + ip: si borrara el de
  la ip, un atacante lo pondría a cero entrando en su propia cuenta
- **Ventana fija**: insistir no la alarga. Precio: en el cambio de ventana caben hasta el doble de intentos
- **IPv6 se cuenta por red /64**, que es lo que recibe una casa; una IPv4 escrita como IPv6 (`::ffff:a.b.c.d`) cuenta como la IPv4
- `RegisterUser` recibe la ip como parámetro y no en su DTO: ese DTO lo comparten el alta por un admin y el CLI, que no limitan nada
- Confirmar la cuenta, cambiar la contraseña y `refresh` no llevan límite: piden un token imposible de adivinar
- Los riesgos que quedan (proxy, dejar fuera a otro, cupos que se gastan insistiendo) están en `docs/deuda.md`
