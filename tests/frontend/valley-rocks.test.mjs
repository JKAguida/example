// Las rocas generadas del valle: las piezas de esculpir (tools/valley-assets/sdf.js), la oclusión por vértice
// (occlusion.js), las recetas de agujas y piedras (rocks.js), el lector .glb del juego (frontend/Games/Valley/glb-reader.js),
// los colores con la paleta (model-colors.js) y los .glb que hay en el repositorio.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-rocks.test.mjs`.
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { check, finish, importFresh, ROOT } from './support/harness.mjs';

const { smoothMin, prism, ellipsoid, plane } = await importFresh('tools/valley-assets/sdf.js');
const { sphereDirections, vertexOcclusion } = await importFresh('tools/valley-assets/occlusion.js');
const { spireRecipe, boulderRecipe, buildRock } = await importFresh('tools/valley-assets/rocks.js');
const { writeGlb } = await importFresh('tools/valley-assets/glb.js');
const { parseGlb } = await importFresh('frontend/Games/Valley/glb-reader.js');
const { rockColors, OCCLUSION_FLOOR } = await importFresh('frontend/Games/Valley/model-colors.js');

const close = (a, b, tolerance = 1e-6) => Math.abs(a - b) <= tolerance;
const toArrayBuffer = (buffer) => buffer.buffer.slice(buffer.byteOffset, buffer.byteOffset + buffer.byteLength);

console.log('== piezas de esculpir ==');
{
    check('unión suave: nunca por encima del mínimo', [[0, 0], [0.2, -0.1], [3, 1]].every(([a, b]) => smoothMin(a, b, 0.5) <= Math.min(a, b)));
    check('  e igual al mínimo cuando las dos están lejos', smoothMin(-2, 3, 0.5) === -2);
    const column = { sides: 6, apothem: 2, angle: 0, height: 10, depth: 4 };
    check('prisma: dentro en el eje, fuera lejos', prism(0, 5, 0, column) < 0 && prism(5, 5, 0, column) > 0);
    check('  la cara está a la apotema (plana)', close(prism(2, 5, 0, column), 0) && close(prism(2, 3, 0, column), 0));
    check('  y la cima a su altura', close(prism(0, 10, 0, column), 0) && prism(0, 10.5, 0, column) > 0);
    const tapered = { ...column, taper: 0.5 };
    check('  con estrechamiento, la cima es más fina que la base', prism(1.5, 9.5, 0, tapered) > 0 && prism(1.5, 0.5, 0, tapered) < 0);
    const leaning = { ...column, lean: [0.2, 0] };
    check('  con inclinación, el eje se desplaza con la altura', prism(2, 9, 0, leaning) < 0 && prism(-1.9, 9, 0, leaning) > 0);
    check('elipsoide y plano: el signo de cada lado', ellipsoid(0, 0, 0, 1, 2, 1) < 0 && ellipsoid(0, 2.5, 0, 1, 2, 1) > 0
        && plane(0, 2, 0, [0, 1, 0], 1) > 0 && plane(0, 0, 0, [0, 1, 0], 1) < 0);
}

console.log('== oclusión ==');
{
    const directions = sphereDirections(64);
    const mean = directions.reduce((m, d) => [m[0] + d[0] / 64, m[1] + d[1] / 64, m[2] + d[2] / 64], [0, 0, 0]);
    check('direcciones unitarias y repartidas (su media es casi cero)',
        directions.every((d) => close(Math.hypot(...d), 1, 1e-9)) && Math.hypot(...mean) < 0.02);
    // Un suelo plano (y < 0 es sólido) con un pozo estrecho y hondo en el origen.
    const ground = (x, y, z) => y;
    const pit = (x, y, z) => (Math.hypot(x, z) < 0.5 && y > -6 ? 1 : y);
    const up = new Float32Array([0, 1, 0]);
    const [open] = vertexOcclusion(ground, new Float32Array([5, 0, 5]), up);
    const [deep] = vertexOcclusion(pit, new Float32Array([0, -5.5, 0]), up);
    check('a cielo abierto, sin oclusión', open === 1, String(open));
    check('  en el fondo de un pozo, casi tapado', deep < 0.2, String(deep));
}

console.log('== agujas ==');
{
    const recipe = spireRecipe(1101);
    check('misma semilla, misma aguja', recipe.density(1.2, 7.3, -0.4) === spireRecipe(1101).density(1.2, 7.3, -0.4));
    check('  otra semilla, otra aguja', recipe.density(1.2, 7.3, -0.4) !== spireRecipe(2202).density(1.2, 7.3, -0.4));
    check('  aire fuera de la caja', recipe.density(recipe.bounds.max[0], 5, 0) > 0 && recipe.density(0, recipe.bounds.max[1], 0) > 0);
    const rock = buildRock(recipe, 0.9, { occlusionRays: 12 }); // basta y va rápido; el generador usa 0,5 m
    const { socket, footprint, height } = rock.extras;
    check('malla con vértices y triángulos', rock.positions.length > 0 && rock.indices.length % 3 === 0);
    check('  el encaje del cristal, en el eje y con su radio', socket && socket.center.join() === '0,0' && socket.radius > 3 && socket.floor > 0,
        JSON.stringify(rock.extras));
    const inHole = [0.3, 0.6, 0.9].flatMap((share) => [socket.floor + 1, height * 0.5, height * 0.9]
        .map((y) => recipe.density(socket.radius * share, y, socket.radius * share * 0.3)));
    check('  el hueco está vacío por encima de su suelo (la roca no atraviesa el cristal)', inHole.every((d) => d > 0));
    check('  y por debajo del suelo hay roca', recipe.density(0, socket.floor - 0.5, 0) < 0);
    const around = Array.from({ length: 8 }, (_, k) => k * Math.PI / 4).map((a) => {
        // Por cada dirección, si a media altura del talud hay roca justo fuera del hueco.
        for (let r = socket.radius + 0.3; r < socket.radius + 5; r += 0.3) if (recipe.density(Math.cos(a) * r, socket.floor + 2, Math.sin(a) * r) < 0) return true;
        return false;
    });
    check('  las rocas lo rodean por todos lados', around.every(Boolean), around.join());
    check('  hay columnas casi tan altas como la aguja junto al hueco', height > 25);
    check('  ocupa a ras de suelo menos que su caja', footprint > 5 && footprint < recipe.bounds.max[0]);
    check('  datos por vértice: RGBA con alfa 255', rock.data.length === rock.positions.length / 3 * 4 && rock.data.every((v, i) => i % 4 !== 3 || v === 255));
    let buried = 0, buriedCount = 0, high = 0, highCount = 0;
    for (let v = 0; v < rock.positions.length / 3; v++) {
        const y = rock.positions[3 * v + 1];
        if (y < -1) { buried += rock.data[4 * v]; buriedCount++; }
        if (y > 8) { high += rock.data[4 * v]; highCount++; }
    }
    check('  lo enterrado, más ocluido que lo alto', buriedCount > 0 && highCount > 0 && buried / buriedCount < high / highCount);
    check('determinista: la misma receta da la misma malla',
        buildRock(spireRecipe(1101), 0.9, { occlusionRays: 12 }).positions.every((v, i) => v === rock.positions[i]));
}

console.log('== piedras ==');
{
    for (const seed of [51, 53]) {
        const rock = buildRock(boulderRecipe(seed), 0.15, { occlusionRays: 12 });
        let minY = Infinity, maxY = -Infinity;
        for (let v = 1; v < rock.positions.length; v += 3) { minY = Math.min(minY, rock.positions[v]); maxY = Math.max(maxY, rock.positions[v]); }
        check(`piedra ${seed}: de un metro, más o menos`, rock.extras.footprint > 0.6 && rock.extras.footprint < 1.5 && rock.extras.height > 0.4 && rock.extras.height < 2.2,
            JSON.stringify(rock.extras));
        check('  con una parte enterrada y otra fuera', minY < 0 && maxY > 0);
        check('  sin encaje de cristal', rock.extras.socket === undefined);
    }
}

console.log('== lector .glb del juego ==');
{
    const positions = new Float32Array([0, 0, 0, 1, 0, 0, 0, 1, 0]);
    const data = new Uint8Array([10, 20, 30, 255, 40, 50, 60, 255, 70, 80, 90, 255]);
    const glb = writeGlb({
        meshes: [{ name: 'spire-0', material: 'roca', indices: [0, 1, 2], extras: { socket: { center: [0, 0], radius: 3, floor: 1 }, footprint: 2 },
            attributes: { POSITION: { array: positions, type: 'VEC3' }, COLOR_0: { array: data, type: 'VEC4' } } }],
        materials: [{ name: 'roca' }],
    });
    const meshes = parseGlb(toArrayBuffer(glb));
    const piece = meshes['spire-0'];
    check('cada malla por su nombre, con extras y material', piece && piece.extras.footprint === 2 && piece.extras.socket.radius === 3 && piece.material === 'roca');
    check('  posiciones en Float32Array, intactas', piece.attributes.POSITION instanceof Float32Array && piece.attributes.POSITION.every((v, i) => v === positions[i]));
    check('  datos en bytes, intactos', piece.attributes.COLOR_0 instanceof Uint8Array && piece.attributes.COLOR_0.every((v, i) => v === data[i]));
    check('  índices de 16 bits', piece.indices instanceof Uint16Array && piece.indices.join() === '0,1,2');
    let threw = false;
    try { parseGlb(new ArrayBuffer(32)); } catch { threw = true; }
    check('rechaza lo que no es un .glb', threw);
}

console.log('== colores con la paleta ==');
{
    const palette = { roca: { r: 0.6, g: 0.5, b: 0.4 }, rocaOscura: { r: 0.4, g: 0.3, b: 0.2 } };
    const colors = rockColors(new Uint8Array([255, 0, 0, 255, 255, 255, 255, 255, 0, 255, 255, 255]), palette, 1.2);
    check('estrato y variación a 0: roca oscura (por la compensación)', close(colors[0], 0.4 * 1.2) && close(colors[1], 0.3 * 1.2) && close(colors[2], 0.2 * 1.2));
    check('  a 1: roca clara', close(colors[4], 0.6 * 1.2) && close(colors[6], 0.4 * 1.2));
    check('  oclusión completa: oscurece hasta el suelo fijado, no a negro', close(colors[8] / colors[4], OCCLUSION_FLOOR) && colors[8] > 0);
    check('  alfa 1', colors[3] === 1 && colors[7] === 1 && colors[11] === 1);
}

console.log('== los modelos del repositorio ==');
{
    const read = (name) => parseGlb(toArrayBuffer(readFileSync(path.join(ROOT, 'frontend/Games/Valley/assets', name))));
    const spires = read('spires.glb');
    const boulders = read('boulders.glb');
    check('spires.glb: cuatro agujas con su encaje y su radio', Object.keys(spires).sort().join() === 'spire-0,spire-1,spire-2,spire-3'
        && Object.values(spires).every((m) => m.extras.socket?.radius > 0 && m.extras.footprint > 0 && m.extras.height > 20));
    check('boulders.glb: seis piedras con su radio', Object.keys(boulders).length === 6 && Object.values(boulders).every((m) => m.extras.footprint > 0));
    check('  todas con normales, datos y la ranura roca', [...Object.values(spires), ...Object.values(boulders)].every((m) =>
        m.material === 'roca' && m.attributes.NORMAL && m.attributes.COLOR_0 instanceof Uint8Array
        && m.attributes.COLOR_0.length / 4 === m.attributes.POSITION.length / 3));
}

finish();
