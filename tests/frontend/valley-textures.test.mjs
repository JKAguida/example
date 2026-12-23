// Las texturas generadas del valle (frontend/Games/Valley/detail-textures.js) y el mapa de mezcla del terreno
// (terrain-mix.js). Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-textures.test.mjs`.
import { check, finish, importFresh } from './support/harness.mjs';

const { DETAIL_KINDS, DETAIL_MEAN, detailHeights, luminancePixels, normalPixels, detailTexturePixels } =
    await importFresh('frontend/Games/Valley/detail-textures.js');
const { mixWeights, mixPixelToWorld, mixMapPixels } = await importFresh('frontend/Games/Valley/terrain-mix.js');
const { valueNoise } = await importFresh('frontend/Games/Valley/noise.js');
const { WORLD, heightAt } = await importFresh('frontend/Games/Valley/terrain.js');
const { riverCenterX } = await importFresh('frontend/Games/Valley/river.js');

const SIZE = 64; // más pequeñas que las de verdad (256): mismas recetas, tests rápidos

console.log('== ruido con periodos distintos ==');
check('valueNoise se repite cada period en x y cada periodY en y',
    Math.abs(valueNoise(0.3, 0.7, 4, 6, 2) - valueNoise(6.3, 2.7, 4, 6, 2)) < 1e-12);
check('  sin periodY, el mismo en los dos ejes (como antes)', valueNoise(0.3, 0.7, 4, 6) === valueNoise(0.3, 0.7, 4, 6, 6));

console.log('== texturas de detalle ==');
check('hay pasto, roca y arena', JSON.stringify(DETAIL_KINDS) === '["grass","rock","sand"]');
for (const kind of DETAIL_KINDS) {
    const heights = detailHeights(kind, SIZE);
    const at = (x, y) => heights[y * SIZE + x];
    let min = Infinity, max = -Infinity, neighbour = 0, seam = 0;
    for (let y = 0; y < SIZE; y++) {
        for (let x = 0; x < SIZE; x++) {
            min = Math.min(min, at(x, y));
            max = Math.max(max, at(x, y));
            if (x > 0) neighbour = Math.max(neighbour, Math.abs(at(x, y) - at(x - 1, y)));
            if (y > 0) neighbour = Math.max(neighbour, Math.abs(at(x, y) - at(x, y - 1)));
        }
        seam = Math.max(seam, Math.abs(at(SIZE - 1, y) - at(0, y)), Math.abs(at(y, SIZE - 1) - at(y, 0)));
    }
    // Float32Array redondea: el mínimo puede quedar en 1e-8 en vez de 0 exacto.
    check(`${kind}: alturas llevadas a [0, 1]`, Math.abs(min) < 1e-6 && Math.abs(max - 1) < 1e-6, `${min} .. ${max}`);
    // Sin costura: saltar del último píxel al primero no cambia más que entre dos vecinos cualesquiera.
    check(`  sin costura al repetirse (borde ${seam.toFixed(3)} ≤ vecinos ${neighbour.toFixed(3)})`, seam <= neighbour + 1e-6);
    check('  es determinista', JSON.stringify(Array.from(detailHeights(kind, SIZE))) === JSON.stringify(Array.from(heights)));

    const { luminance, normal } = detailTexturePixels(kind, SIZE);
    let sum = 0, gray = true;
    for (let i = 0; i < luminance.length; i += 4) {
        sum += luminance[i];
        gray = gray && luminance[i] === luminance[i + 1] && luminance[i] === luminance[i + 2] && luminance[i + 3] === 255;
    }
    const mean = sum / (luminance.length / 4) / 255;
    check('  la máscara es gris y opaca', gray);
    check(`  su gris medio ronda DETAIL_MEAN (${mean.toFixed(3)})`, Math.abs(mean - DETAIL_MEAN) < 0.03);

    let outward = true, unit = true;
    for (let i = 0; i < normal.length; i += 4) {
        const n = [0, 1, 2].map((c) => normal[i + c] / 255 * 2 - 1);
        outward = outward && n[2] > 0;
        unit = unit && Math.abs(Math.hypot(...n) - 1) < 0.02;
    }
    check('  las normales apuntan hacia fuera y miden 1', outward && unit);
}
{
    const flat = new Float32Array(16).fill(0.5);
    const n = normalPixels(flat, 4, 10);
    check('sobre una superficie llana la normal es (0, 0, 1): RGB 128, 128, 255', n[0] === 128 && n[1] === 128 && n[2] === 255);
    const l = luminancePixels(flat, 1);
    check('  y la máscara es el gris medio', l[0] === Math.round(DETAIL_MEAN * 255));
}

console.log('== mapa de mezcla ==');
{
    check('en llano y sobre el agua: pasto (sin roca ni arena)', JSON.stringify(mixWeights(8, 1)) === '{"rock":0,"sand":0}');
    check('  en una ladera muy empinada: roca', mixWeights(8, 0.5).rock === 1);
    check('  bajo el agua: arena', mixWeights(WORLD.waterLevel - 1, 1).sand === 1);
    const nw = mixPixelToWorld(0, 0, 9), se = mixPixelToWorld(8, 8, 9);
    check('la fila 0 es el norte y la columna 0 el oeste', nw.x === -WORLD.size / 2 && nw.z === WORLD.size / 2);
    check('  el último píxel es la esquina sureste', se.x === WORLD.size / 2 && se.z === -WORLD.size / 2);

    const size = 101; // 4 m por píxel
    const pixels = mixMapPixels(size);
    check('el rojo va siempre a 255 (TerrainMaterial multiplica el pasto por él)', pixels.every((v, i) => i % 4 !== 0 || v === 255));
    // El píxel más cercano al centro del río en z = 0 debe ser arena; uno en las colinas, lejos del río, no.
    const step = WORLD.size / (size - 1);
    const pixel = (x, z) => (Math.round((WORLD.size / 2 - z) / step) * size + Math.round((x + WORLD.size / 2) / step)) * 4;
    check('  en el centro del río, arena', pixels[pixel(riverCenterX(0), 0) + 2] === 255);
    const hill = { x: riverCenterX(0) + 90, z: 0 };
    check('  en las colinas, lejos del río, ni arena ni roca',
        heightAt(hill.x, hill.z) > 1 && pixels[pixel(hill.x, hill.z) + 2] === 0 && pixels[pixel(hill.x, hill.z) + 1] < 128);
}

finish();
