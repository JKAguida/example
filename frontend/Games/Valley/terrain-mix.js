/**
 * El mapa de mezcla del terreno: qué textura de detalle va en cada punto. Lo usa TerrainMaterial (librería de materiales de
 * Babylon), que lee los canales así: el rojo multiplica la primera textura (pasto), el verde la cambia por la segunda
 * (roca) y el azul por la tercera (arena). Por eso el rojo va siempre a 1 y la roca y la arena son pesos de 0 a 1.
 * Puro: se prueba en Node (tests/frontend/valley-textures.test.mjs).
 */
import { smoothstep } from './noise.js';
import { WORLD, heightAt } from './terrain.js';

/** 0,8 m por píxel en un mundo de 400 m: más fino que los colores por vértice (cada 2 m). */
export const MIX_SIZE = 512;

/**
 * Los pesos de roca y arena para una altura y una "llaneza" (la componente vertical de la normal: 1 en llano, menos cuanto
 * más empinado). Las mismas reglas que los colores por vértice de terrain-mesh.js: roca en lo empinado, arena en el lecho
 * y en la franja de la orilla.
 */
export function mixWeights(height, flatness) {
    return {
        rock: 1 - smoothstep(0.72, 0.86, flatness),
        sand: 1 - smoothstep(WORLD.waterLevel + 0.3, WORLD.waterLevel + 1.4, height),
    };
}

/**
 * El píxel (px, py) del mapa, en metros del mundo. La fila 0 es el borde norte (z = +size/2) y la columna 0 el oeste
 * (x = -size/2), que es como Babylon reparte las coordenadas de textura en CreateGround con una textura dinámica.
 */
export function mixPixelToWorld(px, py, size = MIX_SIZE) {
    const step = WORLD.size / (size - 1);
    return { x: -WORLD.size / 2 + px * step, z: WORLD.size / 2 - py * step };
}

/** El mapa entero en RGBA. Las alturas se calculan una vez por píxel y la pendiente sale de los vecinos. */
export function mixMapPixels(size = MIX_SIZE) {
    const heights = new Float32Array(size * size);
    for (let py = 0; py < size; py++) {
        for (let px = 0; px < size; px++) {
            const { x, z } = mixPixelToWorld(px, py, size);
            heights[py * size + px] = heightAt(x, z);
        }
    }
    const step = WORLD.size / (size - 1);
    const at = (px, py) => heights[Math.min(size - 1, Math.max(0, py)) * size + Math.min(size - 1, Math.max(0, px))];

    const pixels = new Uint8ClampedArray(size * size * 4);
    for (let py = 0; py < size; py++) {
        for (let px = 0; px < size; px++) {
            const dx = (at(px + 1, py) - at(px - 1, py)) / (2 * step);
            const dz = (at(px, py + 1) - at(px, py - 1)) / (2 * step);
            const flatness = 1 / Math.sqrt(1 + dx * dx + dz * dz);
            const { rock, sand } = mixWeights(at(px, py), flatness);
            const o = (py * size + px) * 4;
            pixels[o] = 255;
            pixels[o + 1] = Math.round(rock * 255);
            pixels[o + 2] = Math.round(sand * 255);
            pixels[o + 3] = 255;
        }
    }
    return pixels;
}
