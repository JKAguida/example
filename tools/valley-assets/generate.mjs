// Genera los modelos del valle en frontend/Games/Valley/assets/ (los .glb van al repositorio: la web no los genera).
// Uso: composer valley-assets   (o: node tools/valley-assets/generate.mjs [--out <carpeta>]). Node 18 o más, sin npm.
// Misma versión del código, mismos archivos: todo sale de semillas fijas.
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { writeGlb } from './glb.js';
import { encodePng } from './png.js';
import { crystalModel } from './crystals.js';
import { FLOWER_KINDS, flowerModel } from './flowers.js';
import { NEEDLE_TEXTURE, needleTexturePixels, opaqueMean, pineModel } from './pines.js';
import { boulderRecipe, buildRock, pebbleRecipe, spireRecipe } from './rocks.js';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const outIndex = process.argv.indexOf('--out');
const OUT = outIndex > 0 ? path.resolve(process.argv[outIndex + 1]) : path.join(ROOT, 'frontend/Games/Valley/assets');

/** Una malla del .glb a partir de lo que dan las recetas (positions, normals, indices, data y, si las hay, uvs). */
function glbMesh(name, material, mesh, extras) {
    const attributes = {
        POSITION: { array: mesh.positions, type: 'VEC3' },
        NORMAL: { array: mesh.normals, type: 'VEC3' },
        COLOR_0: { array: mesh.data, type: 'VEC4' },
    };
    if (mesh.uvs) attributes.TEXCOORD_0 = { array: mesh.uvs, type: 'VEC2' };
    return { name, material, indices: mesh.indices, extras, attributes };
}

/** Las rocas de una familia: una malla por semilla. `cell` es el tamaño del detalle en metros. */
function rocks(prefix, recipe, seeds, cell) {
    const meshes = seeds.map((seed, i) => {
        const rock = buildRock(recipe(seed), cell);
        return glbMesh(`${prefix}-${i}`, 'roca', rock, rock.extras);
    });
    return { meshes, materials: [{ name: 'roca' }] };
}

/** Los pinos: por variante, el tronco con sus ramas y el follaje; la textura de agujas va dentro del archivo. */
function pines(seeds) {
    const pixels = needleTexturePixels();
    const needleMean = Math.round(opaqueMean(pixels) * 1000) / 1000;
    const meshes = seeds.flatMap((seed, i) => {
        const pine = pineModel(seed);
        return [
            glbMesh(`pine-${i}-trunk`, 'tronco', pine.trunk, pine.extras),
            glbMesh(`pine-${i}-needles`, 'agujas', pine.needles, { ...pine.extras, needleMean }),
        ];
    });
    return {
        meshes,
        materials: [{ name: 'tronco' }, { name: 'agujas', texture: 0, alphaCutoff: 0.5, doubleSided: true }],
        textures: [{ png: encodePng(NEEDLE_TEXTURE.width, NEEDLE_TEXTURE.height, pixels), repeat: false }],
    };
}

/** El primer plano: una mata por especie de flor y los grupos de piedrecitas (cantos rodados a 3,5 cm de detalle). */
function meadow(flowerSeeds, pebbleSeeds) {
    const flowers = FLOWER_KINDS.map((_, kind) => {
        const { mesh, extras } = flowerModel(kind, flowerSeeds[kind]);
        return glbMesh(`flower-${kind}`, 'flor', mesh, extras);
    });
    const pebbles = rocks('pebbles', pebbleRecipe, pebbleSeeds, 0.035).meshes;
    return { meshes: [...flowers, ...pebbles], materials: [{ name: 'flor', doubleSided: true }, { name: 'roca' }] };
}

/** Los cristales de las agujas: una malla por semilla, de radio 1 (el juego los escala al encaje de cada aguja). */
function crystals(seeds) {
    const meshes = seeds.map((seed, i) => {
        const { mesh, extras } = crystalModel(seed);
        return glbMesh(`crystal-${i}`, 'cristal', mesh, extras);
    });
    return { meshes, materials: [{ name: 'cristal' }] };
}

/** Cada archivo y cómo se arma. Las semillas son fijas: cambiar una cambia esa variante y nada más. */
const FILES = [
    { file: 'spires.glb', build: () => rocks('spire', spireRecipe, [1101, 2202, 3303, 4404], 0.5) },
    { file: 'crystals.glb', build: () => crystals([601, 602, 603]) },
    { file: 'boulders.glb', build: () => rocks('boulder', boulderRecipe, [51, 52, 53, 54, 55, 56], 0.11) },
    { file: 'pines.glb', build: () => pines([301, 302, 303]) },
    { file: 'meadow.glb', build: () => meadow([81, 82, 83], [71, 72, 73, 74]) },
];

mkdirSync(OUT, { recursive: true });
for (const { file, build } of FILES) {
    const started = Date.now();
    const description = build();
    const glb = writeGlb(description);
    writeFileSync(path.join(OUT, file), glb);
    const { meshes } = description;
    const vertices = meshes.reduce((sum, m) => sum + m.attributes.POSITION.array.length / 3, 0);
    const triangles = meshes.reduce((sum, m) => sum + m.indices.length / 3, 0);
    console.log(`${file}: ${meshes.length} mallas, ${vertices} vértices, ${triangles} triángulos, `
        + `${(glb.length / 1024).toFixed(0)} KB, ${((Date.now() - started) / 1000).toFixed(1)} s`);
}
