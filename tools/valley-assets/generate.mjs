// Genera los modelos del valle en frontend/Games/Valley/assets/ (los .glb van al repositorio: la web no los genera).
// Uso: composer valley-assets   (o: node tools/valley-assets/generate.mjs [--out <carpeta>]). Node 18 o más, sin npm.
// Misma versión del código, mismos archivos: todo sale de semillas fijas.
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { writeGlb } from './glb.js';
import { boulderRecipe, buildRock, spireRecipe } from './rocks.js';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const outIndex = process.argv.indexOf('--out');
const OUT = outIndex > 0 ? path.resolve(process.argv[outIndex + 1]) : path.join(ROOT, 'frontend/Games/Valley/assets');

/**
 * Cada archivo: su nombre, las piezas (una malla por variante) y el tamaño del detalle. Las semillas son fijas: cambiar
 * una cambia esa variante y nada más.
 */
const FILES = [
    { file: 'spires.glb', prefix: 'spire', recipe: spireRecipe, seeds: [1101, 2202, 3303, 4404], cell: 0.45 },
    { file: 'boulders.glb', prefix: 'boulder', recipe: boulderRecipe, seeds: [51, 52, 53, 54, 55, 56], cell: 0.11 },
];

mkdirSync(OUT, { recursive: true });
for (const { file, prefix, recipe, seeds, cell } of FILES) {
    const started = Date.now();
    const meshes = seeds.map((seed, i) => {
        const rock = buildRock(recipe(seed), cell);
        return {
            name: `${prefix}-${i}`,
            material: 'roca',
            indices: rock.indices,
            extras: rock.extras,
            attributes: {
                POSITION: { array: rock.positions, type: 'VEC3' },
                NORMAL: { array: rock.normals, type: 'VEC3' },
                COLOR_0: { array: rock.data, type: 'VEC4' },
            },
        };
    });
    const glb = writeGlb({ meshes, materials: [{ name: 'roca' }] });
    writeFileSync(path.join(OUT, file), glb);
    const vertices = meshes.reduce((sum, m) => sum + m.attributes.POSITION.array.length / 3, 0);
    const triangles = meshes.reduce((sum, m) => sum + m.indices.length / 3, 0);
    console.log(`${file}: ${meshes.length} piezas, ${vertices} vértices, ${triangles} triángulos, `
        + `${(glb.length / 1024).toFixed(0)} KB, ${((Date.now() - started) / 1000).toFixed(1)} s`);
}
