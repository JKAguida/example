/**
 * Codificador PNG mínimo, sin dependencias: RGBA de 8 bits por canal, sin entrelazado, comprimido con el zlib de Node.
 * Lo usa el generador de modelos del valle para las texturas que van dentro de los .glb (las agujas de los pinos, con
 * transparencia). Se prueba en Node (tests/frontend/valley-assets.test.mjs), que lo vuelve a leer.
 */
import { deflateSync } from 'node:zlib';

const SIGNATURE = Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]);

const CRC_TABLE = (() => {
    const table = new Uint32Array(256);
    for (let n = 0; n < 256; n++) {
        let c = n;
        for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
        table[n] = c >>> 0;
    }
    return table;
})();

/** El CRC-32 que PNG pide al final de cada bloque (el mismo que zip y gzip). */
export function crc32(bytes) {
    let c = 0xffffffff;
    for (let i = 0; i < bytes.length; i++) c = CRC_TABLE[(c ^ bytes[i]) & 0xff] ^ (c >>> 8);
    return (c ^ 0xffffffff) >>> 0;
}

function chunk(type, data) {
    const out = Buffer.alloc(12 + data.length);
    out.writeUInt32BE(data.length, 0);
    out.write(type, 4, 'ascii');
    Buffer.from(data.buffer, data.byteOffset, data.length).copy(out, 8);
    out.writeUInt32BE(crc32(out.subarray(4, 8 + data.length)), 8 + data.length);
    return out;
}

/**
 * Un PNG a partir de píxeles RGBA (fila 0 arriba, 4 bytes por píxel). Cada fila va con el filtro "Sub" (resta el píxel
 * de la izquierda): en texturas de ruido comprime algo mejor que sin filtro y no complica el código.
 */
export function encodePng(width, height, rgba) {
    if (rgba.length !== width * height * 4) throw new Error(`encodePng: se esperaban ${width * height * 4} bytes, llegaron ${rgba.length}`);
    const stride = width * 4;
    const raw = Buffer.alloc((stride + 1) * height);
    for (let y = 0; y < height; y++) {
        const row = y * (stride + 1);
        raw[row] = 1; // filtro Sub
        for (let i = 0; i < stride; i++) {
            const left = i >= 4 ? rgba[y * stride + i - 4] : 0;
            raw[row + 1 + i] = (rgba[y * stride + i] - left) & 0xff;
        }
    }
    const header = Buffer.alloc(13);
    header.writeUInt32BE(width, 0);
    header.writeUInt32BE(height, 4);
    header[8] = 8; // bits por canal
    header[9] = 6; // RGBA
    return Buffer.concat([
        SIGNATURE,
        chunk('IHDR', header),
        chunk('IDAT', deflateSync(raw, { level: 9 })),
        chunk('IEND', Buffer.alloc(0)),
    ]);
}
