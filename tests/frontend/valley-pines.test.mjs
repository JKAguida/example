// Los pinos del valle: el generador (tools/valley-assets/pines.js), la textura de agujas, qué pinos van detallados
// (frontend/Games/Valley/pine-lod.js), sus colores (model-colors.js), las texturas que devuelve el lector .glb y el
// pines.glb del repositorio. Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-pines.test.mjs`.
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { check, finish, importFresh, ROOT } from './support/harness.mjs';

const { NEEDLE_TEXTURE, needleTexturePixels, opaqueMean, pineModel } = await importFresh('tools/valley-assets/pines.js');
const { writeGlb } = await importFresh('tools/valley-assets/glb.js');
const { encodePng } = await importFresh('tools/valley-assets/png.js');
const { parseGlb } = await importFresh('frontend/Games/Valley/glb-reader.js');
const { PINE_LOD_STEP, splitTrees, lodMoved } = await importFresh('frontend/Games/Valley/pine-lod.js');
const { needleColors, trunkColors } = await importFresh('frontend/Games/Valley/model-colors.js');

const toArrayBuffer = (buffer) => buffer.buffer.slice(buffer.byteOffset, buffer.byteOffset + buffer.byteLength);
const close = (a, b, tolerance = 1e-6) => Math.abs(a - b) <= tolerance;

console.log('== textura de agujas ==');
{
    const { width, height } = NEEDLE_TEXTURE;
    const pixels = needleTexturePixels();
    const alphaAt = (x, y) => pixels[(y * width + x) * 4 + 3];
    // Opaco: lo que deja el recorte del material (alfa por encima de la mitad).
    let opaque = 0, clear = 0;
    for (let i = 3; i < pixels.length; i += 4) {
        if (pixels[i] >= 128) opaque++;
        if (pixels[i] === 0) clear++;
    }
    check('RGBA del tamaño pedido', pixels.length === width * height * 4);
    check('  con agujas opacas y fondo transparente', opaque > 0 && clear > 0);
    check('  cubre entre un quinto y la mitad (follaje, no una mancha)', opaque / (width * height) > 0.2 && opaque / (width * height) < 0.5,
        (opaque / (width * height)).toFixed(2));
    check('  gris: cada píxel con los tres canales iguales', pixels.every((v, i) => i % 4 === 3 || i % 4 === 0 || v === pixels[i - (i % 4)]));
    check('  el tallo empieza en el borde izquierdo (donde se une a la rama)',
        [height / 2 - 1, height / 2, height / 2 + 1].some((y) => alphaAt(5, y) > 200));
    const mean = opaqueMean(pixels);
    check('  gris medio de lo opaco entre 0,6 y 0,95', mean > 0.6 && mean < 0.95, mean.toFixed(3));
    check('  determinista', needleTexturePixels().every((v, i) => v === pixels[i]));
}

console.log('== un pino ==');
{
    const pine = pineModel(301);
    const { height, crown } = pine.extras;
    check('alto y copa como los conos de lejos (unos 9 m y 2 m de radio)', height > 8.5 && height < 9.5 && crown > 1.8 && crown < 2.6,
        JSON.stringify(pine.extras));
    check('mismo pino con la misma semilla', pineModel(301).needles.positions.every((v, i) => v === pine.needles.positions[i]));
    check('  otro con otra', pineModel(302).needles.positions.length !== pine.needles.positions.length
        || pineModel(302).needles.positions.some((v, i) => v !== pine.needles.positions[i]));

    // Tronco y ramas: cada triángulo mira hacia donde apuntan sus normales (hacia fuera).
    const { positions: P, normals: N, indices: I } = pine.trunk;
    let against = 0;
    for (let i = 0; i < I.length; i += 3) {
        const [a, b, c] = [I[i] * 3, I[i + 1] * 3, I[i + 2] * 3];
        const u = [P[b] - P[a], P[b + 1] - P[a + 1], P[b + 2] - P[a + 2]];
        const w = [P[c] - P[a], P[c + 1] - P[a + 1], P[c + 2] - P[a + 2]];
        const n = [u[1] * w[2] - u[2] * w[1], u[2] * w[0] - u[0] * w[2], u[0] * w[1] - u[1] * w[0]];
        if (n[0] * N[a] + n[1] * N[a + 1] + n[2] * N[a + 2] < 0) against++;
    }
    check('tronco y ramas: ningún triángulo al revés', against === 0, `${against} al revés`);

    const { positions, uvs, data, normals } = pine.needles;
    check('follaje: coordenadas de textura en [0, 1], una por vértice', uvs.length === positions.length / 3 * 2 && uvs.every((v) => v >= 0 && v <= 1));
    check('  datos RGBA con alfa 255', data.length === positions.length / 3 * 4 && data.every((v, i) => i % 4 !== 3 || v === 255));
    check('  normales unitarias y nunca hacia abajo', Array.from({ length: normals.length / 3 }, (_, v) => v).every((v) =>
        close(Math.hypot(normals[3 * v], normals[3 * v + 1], normals[3 * v + 2]), 1, 1e-5) && normals[3 * v + 1] > 0));
    let low = 0, lowCount = 0, high = 0, highCount = 0, widest = 0;
    for (let v = 0; v < positions.length / 3; v++) {
        const [x, y, z] = [positions[3 * v], positions[3 * v + 1], positions[3 * v + 2]];
        const r = Math.hypot(x, z);
        widest = Math.max(widest, r);
        if (y < 3) { low += r; lowCount++; }
        if (y > 7) { high += r; highCount++; }
    }
    check('  silueta de cono: la copa de abajo, más ancha que la de arriba', low / lowCount > 2 * (high / highCount));
    check('  y no más ancha que el cono de lejos con margen (radio < 3,2 m)', widest < 3.2, widest.toFixed(2));
}

console.log('== qué pinos van detallados ==');
{
    const trees = [{ x: 0, z: 0 }, { x: 30, z: 0 }, { x: 0, z: -80 }, { x: 69, z: 0 }];
    const { near, far } = splitTrees(trees, 0, 0, 70);
    check('los de menos de 70 m, cerca; el resto, lejos', near.join() === '0,1,3' && far.join() === '2');
    check('  cada pino en una sola lista', near.length + far.length === trees.length);
    check('se rehace la primera vez', lodMoved(null, 0, 0));
    check('  y cuando la cámara se mueve lo bastante', lodMoved({ x: 0, z: 0 }, PINE_LOD_STEP, 0) && !lodMoved({ x: 0, z: 0 }, PINE_LOD_STEP - 0.1, 0));
}

console.log('== colores ==');
{
    const palette = { pino: { r: 0.2, g: 0.4, b: 0.25 }, pinoClaro: { r: 0.25, g: 0.45, b: 0.3 }, tronco: { r: 0.4, g: 0.25, b: 0.2 } };
    const needles = needleColors(new Uint8Array([255, 0, 0, 255, 255, 255, 0, 255]), palette, 1.25);
    check('follaje: tono 0, verde oscuro; tono 1, verde claro (con la compensación)',
        close(needles[1], 0.4 * 1.25) && close(needles[5], 0.45 * 1.25));
    const trunk = trunkColors(new Uint8Array([255, 255, 0, 255, 255, 0, 0, 255]), palette);
    check('tronco: el tono claro es el color del tronco; el oscuro, un 30 % menos', close(trunk[0], 0.4) && close(trunk[4], 0.4 * 0.7));
}

console.log('== texturas en el lector .glb ==');
{
    const png = encodePng(2, 2, new Uint8Array(16).fill(255));
    const one = { POSITION: { array: new Float32Array([0, 0, 0, 1, 0, 0, 0, 1, 0]), type: 'VEC3' } };
    const meshes = parseGlb(toArrayBuffer(writeGlb({
        meshes: [{ name: 'hojas', material: 'agujas', indices: [0, 1, 2], attributes: one }, { name: 'palo', material: 'tronco', indices: [0, 1, 2], attributes: one }],
        materials: [{ name: 'tronco' }, { name: 'agujas', texture: 0, alphaCutoff: 0.5 }],
        textures: [{ png }],
    })));
    check('la malla con textura trae los bytes de su PNG', meshes.hojas.image instanceof Uint8Array && Buffer.from(meshes.hojas.image).equals(png));
    check('  la que no tiene, nada', meshes.palo.image === undefined);
}

console.log('== pines.glb del repositorio ==');
{
    const meshes = parseGlb(toArrayBuffer(readFileSync(path.join(ROOT, 'frontend/Games/Valley/assets/pines.glb'))));
    const names = Object.keys(meshes).sort();
    check('tres variantes con tronco y follaje', names.join() === ['pine-0-needles', 'pine-0-trunk', 'pine-1-needles', 'pine-1-trunk', 'pine-2-needles', 'pine-2-trunk'].join());
    check('  el follaje con su textura, coordenadas y gris medio', names.filter((n) => n.endsWith('needles')).every((n) =>
        meshes[n].image?.length > 0 && meshes[n].attributes.TEXCOORD_0 && meshes[n].extras.needleMean > 0 && meshes[n].material === 'agujas'));
    check('  el tronco, sin textura', names.filter((n) => n.endsWith('trunk')).every((n) => meshes[n].image === undefined && meshes[n].material === 'tronco'));
}

finish();
