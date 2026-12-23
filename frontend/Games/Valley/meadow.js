/**
 * Dónde van las flores y las piedrecitas del primer plano. Usa las mismas celdas que el pasto (grass.js): cada celda reparte
 * lo suyo con una semilla propia, así da siempre lo mismo y solo se calcula cerca de la cámara.
 *
 * - Las flores crecen en manchas (un ruido suave decide dónde) y cada mancha es casi toda de una especie, como en un prado.
 * - Las piedrecitas se juntan donde las dejaría la naturaleza: en la orilla del río (cantos rodados), al pie de las
 *   agujas (lo que se desprende) y en las laderas empinadas; fuera de ahí, alguna suelta.
 *
 * Puro: se prueba en Node (tests/frontend/valley-meadow.test.mjs).
 */
import { fbm, hash2, seededRandom, smoothstep, valueNoise } from './noise.js';
import { GRASS_CELL } from './grass.js';
import { WORLD, heightAt, slopeAt } from './terrain.js';

/** Especies de flor y grupos de piedrecitas distintos (las mallas de assets/meadow.glb). */
export const FLOWER_KINDS = 3;
export const PEBBLE_KINDS = 4;

/** Lo que crece en la celda (cx, cz): { flowers, pebbles }, cada uno con { x, y, z, scale, rotation, kind }. */
export function meadowCell(cx, cz, { flowersPerCell, pebblesPerCell, spireList = [] }) {
    const random = seededRandom(Math.floor(hash2(cx, cz, WORLD.seed + 41) * 4294967296));
    const flowers = [];
    for (let i = 0; i < flowersPerCell; i++) {
        const x = (cx + random()) * GRASS_CELL, z = (cz + random()) * GRASS_CELL;
        const keep = random(), scale = 1.1 + random() * 0.6, rotation = random() * Math.PI * 2, mix = random();
        if (keep > flowerChance(x, z)) continue;
        const y = heightAt(x, z);
        if (y < WORLD.waterLevel + 0.6 || slopeAt(x, z) > 0.5 || nearSpire(spireList, x, z, 1)) continue;
        flowers.push({ x, y, z, scale, rotation, kind: flowerKind(x, z, mix) });
    }
    const pebbles = [];
    for (let i = 0; i < pebblesPerCell; i++) {
        const x = (cx + random()) * GRASS_CELL, z = (cz + random()) * GRASS_CELL;
        const keep = random(), scale = 0.6 + random() * 0.9, rotation = random() * Math.PI * 2;
        const kind = Math.floor(random() * PEBBLE_KINDS);
        const y = heightAt(x, z);
        // Bajo el agua solo en lo poco hondo, donde se ven a través de ella.
        if (y < WORLD.waterLevel - 0.4 || nearSpire(spireList, x, z, 0)) continue;
        if (keep > pebbleChance(x, y, z, spireList)) continue;
        pebbles.push({ x, y, z, scale, rotation, kind });
    }
    return { flowers, pebbles };
}

/** Probabilidad de flor en (x, z): casi nula fuera de las manchas, alta dentro. */
export function flowerChance(x, z) {
    const patch = fbm(x * 0.045, z * 0.045, { octaves: 3, seed: WORLD.seed + 43 });
    return smoothstep(0.55, 0.72, patch) * 0.9;
}

/** La especie en (x, z): la de su mancha (un ruido muy suave), y de vez en cuando otra mezclada. */
function flowerKind(x, z, mix) {
    const own = Math.min(Math.floor(valueNoise(x * 0.02, z * 0.02, WORLD.seed + 47) * FLOWER_KINDS * 1.6) % FLOWER_KINDS, FLOWER_KINDS - 1);
    return mix < 0.85 ? own : Math.floor(mix * 1000) % FLOWER_KINDS;
}

/** Probabilidad de piedrecitas en (x, y, z): orilla, pie de las agujas, ladera empinada o, si no, alguna suelta. */
export function pebbleChance(x, y, z, spireList = []) {
    const shore = 1 - smoothstep(0.3, 2.2, y - WORLD.waterLevel);
    let foot = 0;
    for (const s of spireList) foot = Math.max(foot, 1 - smoothstep(0, 7, Math.hypot(s.x - x, s.z - z) - s.radius));
    const steep = smoothstep(0.35, 0.8, slopeAt(x, z)) * 0.5;
    return Math.max(shore * 0.85, foot * 0.7, steep, 0.04);
}

function nearSpire(spireList, x, z, margin) {
    return spireList.some((s) => Math.hypot(s.x - x, s.z - z) < s.radius + margin);
}
