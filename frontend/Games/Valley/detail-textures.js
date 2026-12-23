/**
 * Las texturas de detalle del valle (pasto, roca y arena), calculadas aquí mismo con el ruido de noise.js en vez de
 * descargar imágenes (decidido por el usuario el 2026-12-23). Cada una da dos cosas, como arrays de píxeles RGBA que se
 * repiten sin costuras:
 *   - una máscara de luminosidad: gris alrededor de DETAIL_MEAN, que oscurece o aclara el color que ya ponen los vértices
 *     (no es un color nuevo: los colores siguen saliendo de valley.css);
 *   - un mapa de normales: hacia dónde se inclina cada punto, para que la luz dibuje un relieve fino que la malla no tiene.
 * Puro, sin Babylon ni navegador: se prueba en Node (tests/frontend/valley-textures.test.mjs).
 */
import { fbm, smoothstep } from './noise.js';

export const DETAIL_SIZE = 256;
/** Gris medio de las máscaras: quien las use multiplica su color por 1 / DETAIL_MEAN para no oscurecer el conjunto. */
export const DETAIL_MEAN = 0.85;

const TAU = Math.PI * 2;

/**
 * La "altura" de cada textura en (u, v), con u y v en [0, 1). Todos los ruidos y senos tienen un número entero de
 * repeticiones en cada eje, así el borde derecho empalma con el izquierdo y el de arriba con el de abajo.
 */
const RECIPES = {
    // Vetas alargadas en vertical (hojas de pasto) con grano fino encima.
    grass: (u, v, seed) =>
        0.65 * fbm(u * 24, v * 4, { octaves: 3, seed, period: 24, periodY: 4 })
        + 0.35 * fbm(u * 64, v * 64, { octaves: 2, seed: seed + 5, period: 64 }),
    // Estratos ondulados, grano y alguna grieta (donde un ruido pasa justo por la mitad).
    rock: (u, v, seed) => {
        const warp = fbm(u * 4, v * 4, { octaves: 3, seed, period: 4 });
        const strata = 0.5 + 0.5 * Math.sin(TAU * (v * 3 + warp * 1.6));
        const grain = fbm(u * 16, v * 16, { octaves: 4, seed: seed + 9, period: 16 });
        const crack = smoothstep(0, 0.05, Math.abs(fbm(u * 8, v * 8, { octaves: 2, seed: seed + 13, period: 8 }) - 0.5));
        return (0.3 * strata + 0.7 * grain) * (0.55 + 0.45 * crack);
    },
    // Rizos suaves de corriente y grano muy fino.
    sand: (u, v, seed) => {
        const ripple = 0.5 + 0.5 * Math.sin(TAU * (u * 10 + 0.35 * fbm(u * 3, v * 3, { octaves: 2, seed, period: 3 })));
        const grain = fbm(u * 96, v * 96, { octaves: 2, seed: seed + 3, period: 96 });
        return 0.35 * ripple + 0.65 * grain;
    },
};

/** Cuánto contraste lleva la máscara y cuánto relieve el mapa de normales de cada textura. */
const LOOK = {
    grass: { contrast: 0.4, strength: 6 },
    rock: { contrast: 0.6, strength: 12 },
    sand: { contrast: 0.3, strength: 5 },
};

export const DETAIL_KINDS = Object.freeze(Object.keys(RECIPES));

/** Las alturas de una textura, size × size, llevadas a [0, 1] (la más baja vale 0 y la más alta 1). */
export function detailHeights(kind, size = DETAIL_SIZE, seed = 7) {
    const recipe = RECIPES[kind];
    if (!recipe) throw new Error(`Textura desconocida: ${kind}`);
    const heights = new Float32Array(size * size);
    let min = Infinity, max = -Infinity;
    for (let py = 0; py < size; py++) {
        for (let px = 0; px < size; px++) {
            const h = recipe(px / size, py / size, seed);
            heights[py * size + px] = h;
            if (h < min) min = h;
            if (h > max) max = h;
        }
    }
    const range = max - min || 1;
    for (let i = 0; i < heights.length; i++) heights[i] = (heights[i] - min) / range;
    return heights;
}

/**
 * Máscara de luminosidad en RGBA: gris centrado en DETAIL_MEAN, más claro donde la altura supera su media y más oscuro
 * donde no llega, sin pasar de 1 (el blanco).
 */
export function luminancePixels(heights, contrast) {
    let mean = 0;
    for (let i = 0; i < heights.length; i++) mean += heights[i];
    mean /= heights.length;
    const pixels = new Uint8ClampedArray(heights.length * 4);
    for (let i = 0; i < heights.length; i++) {
        const gray = Math.min(1, Math.max(0, DETAIL_MEAN + (heights[i] - mean) * contrast));
        pixels[i * 4] = pixels[i * 4 + 1] = pixels[i * 4 + 2] = Math.round(gray * 255);
        pixels[i * 4 + 3] = 255;
    }
    return pixels;
}

/**
 * Mapa de normales en RGBA a partir de las alturas: la pendiente en cada eje se mide con los vecinos, dando la vuelta en
 * los bordes para que también el relieve empalme. Codificación habitual: cada componente de [-1, 1] pasa a [0, 255] y
 * el azul (lo que apunta hacia fuera) domina.
 */
export function normalPixels(heights, size, strength) {
    const pixels = new Uint8ClampedArray(size * size * 4);
    const at = (px, py) => heights[((py + size) % size) * size + ((px + size) % size)];
    for (let py = 0; py < size; py++) {
        for (let px = 0; px < size; px++) {
            const dx = (at(px + 1, py) - at(px - 1, py)) * strength;
            const dy = (at(px, py + 1) - at(px, py - 1)) * strength;
            const length = Math.hypot(dx, dy, 1);
            const o = (py * size + px) * 4;
            pixels[o] = Math.round(((-dx / length) * 0.5 + 0.5) * 255);
            pixels[o + 1] = Math.round(((-dy / length) * 0.5 + 0.5) * 255);
            pixels[o + 2] = Math.round(((1 / length) * 0.5 + 0.5) * 255);
            pixels[o + 3] = 255;
        }
    }
    return pixels;
}

/** Las dos texturas de un tipo, listas para pasar a una textura de Babylon. */
export function detailTexturePixels(kind, size = DETAIL_SIZE) {
    const heights = detailHeights(kind, size);
    const { contrast, strength } = LOOK[kind];
    return { size, luminance: luminancePixels(heights, contrast), normal: normalPixels(heights, size, strength) };
}
