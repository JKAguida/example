/**
 * Convierte los datos por vértice de los modelos generados (tools/valley-assets/: rojo, oclusión; verde, tono; azul, una
 * variación en las rocas) en colores con la paleta de valley.css, que sigue siendo el único sitio de los colores.
 * Puro: se prueba en Node (tests/frontend/valley-rocks.test.mjs y valley-pines.test.mjs) con objetos { r, g, b }.
 */

/** Lo que oscurece la oclusión completa: no llega a negro, la luz rebotada del valle rellena algo. */
export const OCCLUSION_FLOOR = 0.3;

/**
 * Colores RGBA en coma flotante (lo que Babylon guarda por vértice) a partir de los bytes RGBA de datos.
 * - `tone` (0 a 1, de los datos) elige entre el color oscuro y el claro.
 * - La oclusión oscurece hasta OCCLUSION_FLOOR.
 * - `gain` compensa lo que oscurece la textura del material (1 / su gris medio): el color medio queda en la paleta.
 */
export function toneColors(data, dark, light, gain, tone) {
    const colors = new Float32Array(data.length);
    for (let i = 0; i < data.length; i += 4) {
        const t = tone(data, i);
        const shade = (OCCLUSION_FLOOR + (1 - OCCLUSION_FLOOR) * (data[i] / 255)) * gain;
        colors[i] = (dark.r + (light.r - dark.r) * t) * shade;
        colors[i + 1] = (dark.g + (light.g - dark.g) * t) * shade;
        colors[i + 2] = (dark.b + (light.b - dark.b) * t) * shade;
        colors[i + 3] = 1;
    }
    return colors;
}

/** Rocas: el estrato y la variación eligen entre roca oscura y roca clara. */
export function rockColors(data, { roca, rocaOscura }, gain = 1) {
    return toneColors(data, rocaOscura, roca, gain, (d, i) => (d[i + 1] / 255) * 0.7 + (d[i + 2] / 255) * 0.3);
}

/** Follaje de los pinos: del verde oscuro al claro según el tono (las puntas de las ramas, más claras). */
export function needleColors(data, { pino, pinoClaro }, gain = 1) {
    return toneColors(data, pino, pinoClaro, gain, (d, i) => d[i + 1] / 255);
}

/** Troncos y ramas: el color del tronco, con vetas algo más oscuras según el tono. */
export function trunkColors(data, { tronco }, gain = 1) {
    const dark = { r: tronco.r * 0.7, g: tronco.g * 0.7, b: tronco.b * 0.7 };
    return toneColors(data, dark, tronco, gain, (d, i) => d[i + 1] / 255);
}
