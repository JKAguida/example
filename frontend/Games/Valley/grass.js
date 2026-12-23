/**
 * Dónde van las matas de pasto: el mundo se divide en celdas de GRASS_CELL metros y cada celda reparte sus matas con un
 * generador cuya semilla sale de la propia celda. Así una celda da siempre las mismas matas, se pida en el orden que se
 * pida, y solo hace falta calcular las que quedan cerca de la cámara. Puro: se prueba en Node
 * (tests/frontend/valley-grass.test.mjs).
 */
import { fbm, hash2, seededRandom, smoothstep } from './noise.js';
import { WORLD, heightAt, slopeAt } from './terrain.js';

export const GRASS_CELL = 8;

/**
 * Las matas de la celda (cx, cz), que cubre de cx·8 a cx·8+8 en x y lo mismo en z. Fuera del agua y de su orilla
 * mojada, de las laderas empinadas y de las agujas; más densas donde un ruido suave lo dice (praderas y claros).
 */
export function grassCell(cx, cz, { perCell, spireList = [] }) {
    const random = seededRandom(Math.floor(hash2(cx, cz, WORLD.seed + 31) * 4294967296));
    const tufts = [];
    for (let i = 0; i < perCell; i++) {
        const x = (cx + random()) * GRASS_CELL;
        const z = (cz + random()) * GRASS_CELL;
        const keep = random();
        const scale = 0.7 + random() * 0.6;
        const rotation = random() * Math.PI * 2;
        const shade = 0.85 + random() * 0.25;
        const density = smoothstep(0.32, 0.6, fbm(x * 0.04, z * 0.04, { octaves: 3, seed: WORLD.seed + 33 }));
        if (keep > 0.15 + 0.85 * density) continue;
        const y = heightAt(x, z);
        if (y < WORLD.waterLevel + 0.5) continue;
        if (spireList.some((s) => Math.hypot(s.x - x, s.z - z) < s.radius + 1)) continue;
        if (slopeAt(x, z) > 0.55) continue;
        tufts.push({ x, y, z, scale, rotation, shade });
    }
    return tufts;
}

/** Las celdas que tocan el círculo de radio `radius` alrededor de (x, z), dentro del mundo. */
export function cellsAround(x, z, radius) {
    const half = WORLD.size / 2;
    const first = (v) => Math.floor(Math.max(-half, v - radius) / GRASS_CELL);
    const last = (v) => Math.floor((Math.min(half, v + radius) - 1e-9) / GRASS_CELL);
    const cells = [];
    for (let cx = first(x); cx <= last(x); cx++) {
        for (let cz = first(z); cz <= last(z); cz++) {
            // El punto de la celda más cercano a (x, z): si está dentro del radio, la celda toca el círculo.
            const nx = Math.min(Math.max(x, cx * GRASS_CELL), (cx + 1) * GRASS_CELL);
            const nz = Math.min(Math.max(z, cz * GRASS_CELL), (cz + 1) * GRASS_CELL);
            if (Math.hypot(nx - x, nz - z) <= radius) cells.push([cx, cz]);
        }
    }
    return cells;
}

/** La celda en la que cae (x, z). */
export function cellOf(x, z) {
    return [Math.floor(x / GRASS_CELL), Math.floor(z / GRASS_CELL)];
}
