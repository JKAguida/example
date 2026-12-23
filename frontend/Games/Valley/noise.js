/**
 * Ruido de valor en 2D, determinista y sin dependencias: la base del relieve, de las manchas de bosque y de las ondas del
 * agua. Mismo punto y misma semilla dan siempre el mismo valor, así el valle sale igual en cada visita y en los tests.
 * No usa Babylon ni el navegador: se prueba en Node (tests/frontend/valley-terrain.test.mjs).
 */

/** Un número en [0, 1) para cada punto entero de la rejilla y cada semilla (mezcla de enteros de 32 bits). */
export function hash2(ix, iy, seed) {
    let h = Math.imul(ix | 0, 374761393) ^ Math.imul(iy | 0, 668265263) ^ Math.imul(seed | 0, 1442695041);
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    h ^= h >>> 16;
    return (h >>> 0) / 4294967296;
}

/**
 * Ruido de valor en (x, y), en [0, 1). Interpola los valores de las cuatro esquinas de la celda con una curva suave, para
 * que no se noten las aristas de la rejilla. Con `period` se repite cada `period` unidades en x y cada `periodY` en y (por
 * defecto, el mismo): sirve para una textura que se repite sin costuras, también con vetas alargadas en un eje.
 */
export function valueNoise(x, y, seed = 0, period = 0, periodY = period) {
    const ix = Math.floor(x);
    const iy = Math.floor(y);
    const fx = x - ix;
    const fy = y - iy;
    const wrap = (n, p) => (p > 0 ? ((n % p) + p) % p : n);
    const x0 = wrap(ix, period), x1 = wrap(ix + 1, period), y0 = wrap(iy, periodY), y1 = wrap(iy + 1, periodY);

    const u = fx * fx * (3 - 2 * fx);
    const v = fy * fy * (3 - 2 * fy);
    const top = lerp(hash2(x0, y0, seed), hash2(x1, y0, seed), u);
    const bottom = lerp(hash2(x0, y1, seed), hash2(x1, y1, seed), u);
    return lerp(top, bottom, v);
}

/**
 * Varias capas de ruido, cada una con el doble de detalle y la mitad de fuerza (fBm): colinas grandes con ondulaciones
 * pequeñas encima. Devuelve un valor en [0, 1).
 */
export function fbm(x, y, { octaves = 4, seed = 0, period = 0, periodY = period } = {}) {
    let sum = 0;
    let amplitude = 1;
    let total = 0;
    let frequency = 1;
    for (let i = 0; i < octaves; i++) {
        sum += amplitude * valueNoise(x * frequency, y * frequency, seed + i * 101, period * frequency, periodY * frequency);
        total += amplitude;
        amplitude *= 0.5;
        frequency *= 2;
    }
    return sum / total;
}

/** Un número en [0, 1) para cada punto entero de una rejilla 3D y cada semilla. */
export function hash3(ix, iy, iz, seed) {
    return hash2(ix, (iy | 0) ^ Math.imul(iz | 0, 1013904223), seed);
}

/**
 * Ruido de valor en 3D, en [0, 1): como valueNoise, interpolando las ocho esquinas del cubo. Lo usa el generador de
 * modelos (tools/valley-assets/) para esculpir rocas en volumen.
 */
export function valueNoise3(x, y, z, seed = 0) {
    const ix = Math.floor(x), iy = Math.floor(y), iz = Math.floor(z);
    const fx = x - ix, fy = y - iy, fz = z - iz;
    const u = fx * fx * (3 - 2 * fx);
    const v = fy * fy * (3 - 2 * fy);
    const w = fz * fz * (3 - 2 * fz);
    const corner = (dx, dy, dz) => hash3(ix + dx, iy + dy, iz + dz, seed);
    const bottom = lerp(lerp(corner(0, 0, 0), corner(1, 0, 0), u), lerp(corner(0, 1, 0), corner(1, 1, 0), u), v);
    const top = lerp(lerp(corner(0, 0, 1), corner(1, 0, 1), u), lerp(corner(0, 1, 1), corner(1, 1, 1), u), v);
    return lerp(bottom, top, w);
}

/** Varias capas de ruido 3D (fBm), en [0, 1). */
export function fbm3(x, y, z, { octaves = 4, seed = 0 } = {}) {
    let sum = 0, amplitude = 1, total = 0, frequency = 1;
    for (let i = 0; i < octaves; i++) {
        sum += amplitude * valueNoise3(x * frequency, y * frequency, z * frequency, seed + i * 101);
        total += amplitude;
        amplitude *= 0.5;
        frequency *= 2;
    }
    return sum / total;
}

export function lerp(a, b, t) {
    return a + (b - a) * t;
}

/** 0 por debajo de `edge0`, 1 por encima de `edge1` y una curva suave entre los dos. */
export function smoothstep(edge0, edge1, x) {
    const t = Math.min(1, Math.max(0, (x - edge0) / (edge1 - edge0)));
    return t * t * (3 - 2 * t);
}

/** Generador de números en [0, 1) con semilla (mulberry32): la misma semilla da la misma secuencia. */
export function seededRandom(seed) {
    let state = seed | 0;
    return () => {
        state = (state + 0x6D2B79F5) | 0;
        let t = Math.imul(state ^ (state >>> 15), 1 | state);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}
