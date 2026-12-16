/**
 * El texto para el usuario de una respuesta de error de la API: el `msg` del servidor, salvo cuando se pasó de
 * intentos (TOO_MANY_ATTEMPTS) y el servidor dice cuánto falta; entonces, los minutos de espera.
 */
export function errorMessage(body) {
    if (body.code !== 'TOO_MANY_ATTEMPTS') return body.msg;

    const seconds = body.data?.retryAfterSeconds;
    if (!Number.isFinite(seconds) || seconds <= 0) return body.msg;

    // Hacia arriba: si se redondea hacia abajo, quien vuelve a la hora indicada sigue bloqueado.
    const minutes = Math.ceil(seconds / 60);
    return `Demasiados intentos. Vuelve a intentarlo en ${minutes} ${minutes === 1 ? 'minuto' : 'minutos'}.`;
}
