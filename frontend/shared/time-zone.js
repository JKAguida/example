/** La zona con la que se vuelve a pedir algo cuando el servidor no reconoce la del navegador. */
export const FALLBACK_ZONE = 'UTC';

/** La zona horaria del navegador ("America/Mexico_City"), o UTC si no la da. */
export function browserTimeZone() {
    try {
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
        return typeof zone === 'string' && zone !== '' ? zone : FALLBACK_ZONE;
    } catch {
        return FALLBACK_ZONE;
    }
}
