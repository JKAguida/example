/*
 * UUIDv7 (RFC 9562) generado en el navegador: el id de una sesión de entrenamiento, que se crea al pulsar "Iniciar
 * rutina" aunque no haya red. Es el mismo formato que genera el servidor (UUIDv7::fromString lo comprueba): 48 bits con
 * los milisegundos desde 1970, la versión 7, 12 bits al azar, la variante RFC (10) y 62 bits al azar, en minúsculas y
 * con guiones. crypto.randomUUID() no sirve: da un v4.
 */

/**
 * @param {number} now milisegundos desde 1970 (por defecto, Date.now())
 * @param {(bytes: Uint8Array) => Uint8Array} fillRandom rellena los bytes al azar (por defecto, crypto.getRandomValues)
 * @returns {string} "019b1c2e-…"
 */
export function uuidv7(now = Date.now(), fillRandom = bytes => globalThis.crypto.getRandomValues(bytes)) {
    const random = new Uint8Array(10);
    fillRandom(random);
    const bytes = new Uint8Array(16);
    // Los milisegundos, big-endian, en los 6 primeros bytes. Con divisiones: los operadores de bits de JS cortan a 32.
    let ms = now;
    for (let i = 5; i >= 0; i--) {
        bytes[i] = ms % 256;
        ms = Math.floor(ms / 256);
    }
    bytes.set(random, 6);
    bytes[6] = 0x70 | (bytes[6] & 0x0f); // versión 7
    bytes[8] = 0x80 | (bytes[8] & 0x3f); // variante RFC: 10xx
    const hex = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
