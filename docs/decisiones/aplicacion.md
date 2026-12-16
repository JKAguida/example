# Aplicación

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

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
  porque delatan una reutilización (decidido el 2026-12-07). Desde el 2026-12-15 borra también los contadores de intentos caducados;
  el comando conserva su nombre para no romper un cron
- `RegisterUser` valida los cuatro value objects antes de contar el intento, aunque `CreateUserService` los vuelva a validar: lo mal
  escrito no debe gastar cupo. Mismo orden en los dos sitios, para que el error sea el mismo (2026-12-15)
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

