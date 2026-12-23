/**
 * Convierte los datos por vértice de una roca generada (rojo: oclusión, verde: estrato, azul: variación; ver
 * tools/valley-assets/rocks.js) en colores con la paleta de valley.css, que sigue siendo el único sitio de los colores.
 * Puro: se prueba en Node (tests/frontend/valley-rocks.test.mjs) con una paleta de objetos { r, g, b }.
 */

/** Lo que oscurece la oclusión completa: no llega a negro, la luz rebotada del valle rellena algo. */
export const OCCLUSION_FLOOR = 0.3;

/**
 * Colores RGBA en coma flotante (lo que Babylon guarda por vértice) a partir de los bytes RGBA de datos.
 * - El estrato y la variación eligen entre roca oscura y roca clara.
 * - La oclusión oscurece las grietas, las juntas y la base.
 * - `gain` compensa lo que oscurece la textura de detalle (1 / DETAIL_MEAN): el color medio queda en la paleta.
 */
export function rockColors(data, { roca, rocaOscura }, gain = 1) {
    const colors = new Float32Array(data.length);
    for (let i = 0; i < data.length; i += 4) {
        const occlusion = data[i] / 255;
        const tone = (data[i + 1] / 255) * 0.7 + (data[i + 2] / 255) * 0.3;
        const light = (OCCLUSION_FLOOR + (1 - OCCLUSION_FLOOR) * occlusion) * gain;
        colors[i] = (rocaOscura.r + (roca.r - rocaOscura.r) * tone) * light;
        colors[i + 1] = (rocaOscura.g + (roca.g - rocaOscura.g) * tone) * light;
        colors[i + 2] = (rocaOscura.b + (roca.b - rocaOscura.b) * tone) * light;
        colors[i + 3] = 1;
    }
    return colors;
}
