// Los cristales del valle: el generador (tools/valley-assets/crystals.js) y el crystals.glb del repositorio. Se ejecuta con
// `composer test-frontend` (todos) o `node tests/frontend/valley-crystals.test.mjs`.
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { check, finish, importFresh, ROOT } from './support/harness.mjs';

const { STRIPS, crystalModel } = await importFresh('tools/valley-assets/crystals.js');
const { writeGlb } = await importFresh('tools/valley-assets/glb.js');
const { parseGlb } = await importFresh('frontend/Games/Valley/glb-reader.js');

const SEEDS = [601, 602, 603];
const toArrayBuffer = (buffer) => buffer.buffer.slice(buffer.byteOffset, buffer.byteOffset + buffer.byteLength);

/** Lo que se mide de una malla: aristas abiertas, volumen con signo y normales que no siguen el sentido del triángulo. */
function measure({ positions: P, normals: N, indices: I }) {
    const key = (i) => [P[3 * i], P[3 * i + 1], P[3 * i + 2]].map((v) => v.toFixed(5)).join(',');
    const edges = new Map();
    let volume = 0, wrongNormals = 0;
    for (let t = 0; t < I.length; t += 3) {
        const [a, b, c] = [I[t], I[t + 1], I[t + 2]];
        const A = [P[3 * a], P[3 * a + 1], P[3 * a + 2]], B = [P[3 * b], P[3 * b + 1], P[3 * b + 2]], C = [P[3 * c], P[3 * c + 1], P[3 * c + 2]];
        volume += (A[0] * (B[1] * C[2] - B[2] * C[1]) - A[1] * (B[0] * C[2] - B[2] * C[0]) + A[2] * (B[0] * C[1] - B[1] * C[0])) / 6;
        const u = [B[0] - A[0], B[1] - A[1], B[2] - A[2]], v = [C[0] - A[0], C[1] - A[1], C[2] - A[2]];
        const cross = [u[1] * v[2] - u[2] * v[1], u[2] * v[0] - u[0] * v[2], u[0] * v[1] - u[1] * v[0]];
        for (const i of [a, b, c]) if (cross[0] * N[3 * i] + cross[1] * N[3 * i + 1] + cross[2] * N[3 * i + 2] <= 0) wrongNormals++;
        for (const [p, q] of [[a, b], [b, c], [c, a]]) {
            const edge = [key(p), key(q)].sort().join('|');
            edges.set(edge, (edges.get(edge) ?? 0) + 1);
        }
    }
    const open = [...edges.values()].filter((count) => count !== 2).length;
    return { open, volume, wrongNormals };
}

console.log('== la malla ==');
for (const seed of SEEDS) {
    const { mesh, extras } = crystalModel(seed);
    const { positions: P, data: D } = mesh;
    const { open, volume, wrongNormals } = measure(mesh);
    // Cerrada: si quedara una tapa por dentro o un hueco, alguna arista no tendría exactamente dos triángulos (así se veía
    // "empalmado" el cristal de tres cilindros).
    check(`semilla ${seed}: cerrada, cada arista en dos triángulos`, open === 0, `${open} aristas mal`);
    check('  hacia fuera (volumen positivo con el sentido antihorario de glTF)', volume > 0, volume.toFixed(2));
    check('  cada normal sigue el sentido de su triángulo (caras planas)', wrongNormals === 0, String(wrongNormals));
    let top = -Infinity, bottom = Infinity, apex = null, widest = 0;
    for (let i = 0; i < P.length; i += 3) {
        if (P[i + 1] > top) [top, apex] = [P[i + 1], [P[i], P[i + 2]]];
        bottom = Math.min(bottom, P[i + 1]);
        widest = Math.max(widest, Math.hypot(P[i], P[i + 2]));
    }
    check('  la base en y = 0 y el alto en extras', bottom === 0 && Math.abs(top - extras.height) < 1e-3, `${bottom}, ${top} / ${extras.height}`);
    check('  largo y estrecho: entre 12 y 17 veces el radio', top / widest > 12 && top / widest < 17, (top / widest).toFixed(1));
    check('  la punta, fuera del eje (una cara grande inclinada, no una pirámide centrada)', Math.hypot(...apex) > 0.2, Math.hypot(...apex).toFixed(2));
    // Estrías: con un hexágono liso habría seis normales horizontales distintas; con franjas, una por franja.
    const sides = new Set();
    for (let i = 0; i < mesh.normals.length; i += 3) {
        if (Math.abs(mesh.normals[i + 1]) < 1e-6) sides.add(`${mesh.normals[i].toFixed(3)},${mesh.normals[i + 2].toFixed(3)}`);
    }
    check(`  estrías: ${6 * STRIPS} caras en el cuerpo, no 6`, sides.size === 6 * STRIPS, String(sides.size));
    let heightOk = true, bodyTop = -Infinity, tipBottom = Infinity, toneSpread = new Set();
    for (let v = 0; v < P.length / 3; v++) {
        if (Math.abs(D[4 * v] - Math.round((P[3 * v + 1] / extras.height) * 255)) > 0) heightOk = false;
        if (D[4 * v + 2] === 255) tipBottom = Math.min(tipBottom, P[3 * v + 1]);
        else bodyTop = Math.max(bodyTop, P[3 * v + 1]);
        toneSpread.add(D[4 * v + 1]);
    }
    check('  datos: rojo, la altura dentro del cristal', heightOk);
    // La punta (azul 255) empieza donde acaba el cuerpo: los puntos de ese borde están en los dos.
    check('  datos: azul marca la punta, todo por encima del cuerpo', tipBottom >= bodyTop - 1e-5 && tipBottom > top * 0.7,
        `${tipBottom.toFixed(2)} / ${bodyTop.toFixed(2)}`);
    check('  datos: verde, tonos distintos por franja', toneSpread.size > STRIPS * 3, String(toneSpread.size));
}
{
    const a = crystalModel(601), b = crystalModel(601), c = crystalModel(602);
    check('determinista: misma semilla, misma malla', a.mesh.positions.every((v, i) => v === b.mesh.positions[i]));
    check('  otra semilla, otro cristal', a.mesh.positions.length !== c.mesh.positions.length
        || a.mesh.positions.some((v, i) => v !== c.mesh.positions[i]));
}

console.log('== crystals.glb del repositorio ==');
{
    const bytes = readFileSync(path.join(ROOT, 'frontend/Games/Valley/assets/crystals.glb'));
    const meshes = parseGlb(toArrayBuffer(bytes));
    const names = Object.keys(meshes).sort();
    check('tres variantes de material cristal', names.join() === 'crystal-0,crystal-1,crystal-2'
        && names.every((n) => meshes[n].material === 'cristal' && meshes[n].extras.height > 12));
    // Si alguien cambia el generador y no regenera, el archivo subido ya no es lo que sale del código.
    const fresh = writeGlb({
        meshes: SEEDS.map((seed, i) => {
            const { mesh, extras } = crystalModel(seed);
            return {
                name: `crystal-${i}`, material: 'cristal', indices: mesh.indices, extras, attributes: {
                    POSITION: { array: mesh.positions, type: 'VEC3' },
                    NORMAL: { array: mesh.normals, type: 'VEC3' },
                    COLOR_0: { array: mesh.data, type: 'VEC4' },
                },
            };
        }),
        materials: [{ name: 'cristal' }],
    });
    check('  igual byte a byte a lo que genera el código (composer valley-assets)', Buffer.compare(fresh, bytes) === 0);
}

finish();
