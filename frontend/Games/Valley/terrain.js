/**
 * El relieve del valle: una sola función, heightAt(x, z), que dice a qué altura está el suelo en cada punto. De ella salen
 * la malla del terreno y, en la entrega 2, la forma de colisión de Havok: así lo que se ve y lo que se pisa coinciden.
 * Pura: se prueba en Node (tests/frontend/valley-terrain.test.mjs).
 *
 * Unidades en metros. El mundo es un cuadrado de WORLD.size de lado centrado en el origen; el agua es un plano a la altura
 * WORLD.waterLevel, y el terreno queda por encima salvo en el cauce, que se talla por debajo.
 */
import { fbm, lerp, smoothstep } from './noise.js';
import { distanceToRiver, riverHalfWidth } from './river.js';

export const WORLD = Object.freeze({
    size: 400,
    waterLevel: 0,
    seed: 20261223,
});

/** Altura del lecho del río bajo el agua (en el centro del cauce). */
const RIVER_BED = -1.4;
/** Ancho de la ladera que baja de las colinas al agua, a cada lado del río. */
const BANK_WIDTH = 26;

/** Altura de las colinas sin el río ni las montañas del borde: suaves, entre 1,5 y unos 11 m, con detalle pequeño encima. */
export function hillsAt(x, z) {
    const broad = fbm(x * 0.006, z * 0.006, { octaves: 4, seed: WORLD.seed });
    const detail = fbm(x * 0.05, z * 0.05, { octaves: 2, seed: WORLD.seed + 7 });
    return 1.5 + broad * 9 + detail * 1.2;
}

/**
 * Montañas en el borde del mundo: el suelo sube en el último cuarto de cada lado, para que el valle termine en lomas en
 * vez de en un corte. Detrás de ellas solo hay cielo y niebla.
 */
function edgeRise(x, z) {
    const half = WORLD.size / 2;
    const r = Math.max(Math.abs(x), Math.abs(z)) / half;
    return smoothstep(0.72, 1, r) * 38;
}

/**
 * La altura del suelo en (x, z): las colinas, bajadas hacia el río hasta el lecho, bajo el agua. Las montañas del borde se
 * suman después de tallar el río: así el río nace entre las lomas del borde (su lecho sube por encima del agua) en vez de
 * abrirles un cañón de paredes verticales.
 */
export function heightAt(x, z) {
    const halfWidth = riverHalfWidth(z);
    const fromWater = distanceToRiver(x, z) - halfWidth;
    // 0 dentro del agua, 1 a BANK_WIDTH metros de la orilla: entre medias, la ladera.
    const t = smoothstep(-halfWidth * 0.6, BANK_WIDTH, fromWater);
    return lerp(RIVER_BED, hillsAt(x, z), t) + edgeRise(x, z);
}

/** Si en (x, z) el suelo queda bajo el agua. */
export function isUnderwater(x, z) {
    return heightAt(x, z) < WORLD.waterLevel;
}

/** Pendiente aproximada en (x, z): cuántos metros sube el suelo por cada metro en horizontal (0 es llano). */
export function slopeAt(x, z, step = 0.5) {
    const dx = (heightAt(x + step, z) - heightAt(x - step, z)) / (2 * step);
    const dz = (heightAt(x, z + step) - heightAt(x, z - step)) / (2 * step);
    return Math.sqrt(dx * dx + dz * dz);
}
