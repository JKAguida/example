/**
 * Dónde va cada cosa en el valle: las agujas de roca con sus cristales, los pinos y las piedras sueltas. Todo sale de un
 * generador con semilla, así que el valle es siempre el mismo, y de reglas que se comprueban en Node
 * (tests/frontend/valley-layout.test.mjs): nada dentro del río, nada encima del punto de partida, las agujas separadas.
 */
import { fbm, seededRandom } from './noise.js';
import { distanceToRiver, riverCenterX, riverHalfWidth } from './river.js';
import { WORLD, heightAt, slopeAt } from './terrain.js';

/** Dónde empieza el jugador (y la cámara provisional): al sur, en la orilla, mirando hacia el norte, río arriba. */
export function spawnPoint() {
    const z = -120;
    const x = riverCenterX(z) + riverHalfWidth(z) + 14;
    return { x, z, y: heightAt(x, z), headingDegrees: 0 };
}

/** Radio alrededor del punto de partida sin agujas ni pinos, para que la primera vista quede despejada. */
const CLEAR_RADIUS = 18;
/** Hasta dónde se colocan cosas: dentro de las colinas, sin subir a las montañas del borde. */
const PLAYABLE_HALF = WORLD.size / 2 * 0.7;

/**
 * Las agujas de roca, cada una con su cristal encima. Se reparten río arriba desde el punto de partida (al norte, donde
 * mira la primera vista), a los dos lados del río y separadas entre sí.
 */
export function spires({ count = 6, seed = WORLD.seed } = {}) {
    const random = seededRandom(seed + 1);
    const spawn = spawnPoint();
    const placed = [];
    for (let attempt = 0; attempt < 2000 && placed.length < count; attempt++) {
        const z = spawn.z + 40 + random() * (PLAYABLE_HALF - spawn.z - 40);
        const side = random() < 0.5 ? -1 : 1;
        const x = riverCenterX(z) + side * (riverHalfWidth(z) + 14 + random() * 70);
        const radius = 6 + random() * 5;
        if (Math.abs(x) > PLAYABLE_HALF) continue;
        if (distanceToRiver(x, z) < riverHalfWidth(z) + radius + 4) continue;
        if (placed.some((s) => Math.hypot(s.x - x, s.z - z) < 55)) continue;
        placed.push({
            x,
            z,
            radius,
            rockHeight: 22 + random() * 18,
            crystalHeight: 24 + random() * 22,
            crystalRadius: 1.8 + random() * 1.2,
            rotation: random() * Math.PI * 2,
            pillars: 5 + Math.floor(random() * 3),
            seed: Math.floor(random() * 1e9),
        });
    }
    return placed;
}

/**
 * Los pinos: en manchas de bosque (donde un ruido suave pasa de un umbral) y algunos sueltos, fuera del río y de su orilla,
 * lejos de las agujas y del punto de partida, y no en las laderas muy empinadas.
 */
export function trees({ candidates = 2600, seed = WORLD.seed, spireList = spires() } = {}) {
    const random = seededRandom(seed + 2);
    const spawn = spawnPoint();
    const result = [];
    for (let i = 0; i < candidates; i++) {
        const x = (random() * 2 - 1) * PLAYABLE_HALF;
        const z = (random() * 2 - 1) * PLAYABLE_HALF;
        const forest = fbm(x * 0.012, z * 0.012, { octaves: 3, seed: seed + 3 });
        const keep = random();
        // En las manchas de bosque se queda casi todo; fuera, uno de cada cuarenta (pinos sueltos, como en la imagen).
        if (!(forest > 0.58 ? keep < 0.85 : keep < 0.025)) continue;
        if (!isClearGround(x, z, spawn, spireList, 3)) continue;
        result.push({
            x,
            z,
            y: heightAt(x, z),
            scale: 0.75 + random() * 0.7,
            rotation: random() * Math.PI * 2,
        });
    }
    return result;
}

/** Piedras sueltas: unas en las orillas y dentro del agua (asoman del río, como en la imagen) y otras por las colinas. */
export function boulders({ count = 70, seed = WORLD.seed, spireList = spires() } = {}) {
    const random = seededRandom(seed + 4);
    const spawn = spawnPoint();
    const result = [];
    for (let attempt = 0; attempt < count * 20 && result.length < count; attempt++) {
        const nearRiver = random() < 0.45;
        const z = (random() * 2 - 1) * PLAYABLE_HALF;
        const x = nearRiver
            ? riverCenterX(z) + (random() * 2 - 1) * (riverHalfWidth(z) + 6)
            : (random() * 2 - 1) * PLAYABLE_HALF;
        const size = 0.6 + random() * (nearRiver ? 1.8 : 1.2);
        if (Math.hypot(x - spawn.x, z - spawn.z) < CLEAR_RADIUS * 0.5) continue;
        if (spireList.some((s) => Math.hypot(s.x - x, s.z - z) < s.radius + size + 2)) continue;
        result.push({
            x,
            z,
            y: heightAt(x, z),
            size,
            stretch: 0.6 + random() * 0.5,
            rotation: random() * Math.PI * 2,
        });
    }
    return result;
}

/** Si en (x, z) cabe algo: fuera del agua y de la orilla, lejos del inicio y de las agujas, y sin mucha pendiente. */
function isClearGround(x, z, spawn, spireList, margin) {
    if (distanceToRiver(x, z) < riverHalfWidth(z) + margin + 2) return false;
    if (Math.hypot(x - spawn.x, z - spawn.z) < CLEAR_RADIUS) return false;
    if (spireList.some((s) => Math.hypot(s.x - x, s.z - z) < s.radius + margin + 2)) return false;
    if (heightAt(x, z) < WORLD.waterLevel + 0.6) return false;
    return slopeAt(x, z) < 0.6;
}
