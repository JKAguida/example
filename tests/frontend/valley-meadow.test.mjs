// El primer plano del valle: las flores y las piedrecitas que genera tools/valley-assets/ (flowers.js, pebbleRecipe de
// rocks.js), sus colores (model-colors.js), dónde van (frontend/Games/Valley/meadow.js) y el meadow.glb del repositorio.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-meadow.test.mjs`.
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { check, finish, importFresh, ROOT } from './support/harness.mjs';

const { FLOWER_KINDS, PART, flowerModel } = await importFresh('tools/valley-assets/flowers.js');
const { buildRock, pebbleRecipe } = await importFresh('tools/valley-assets/rocks.js');
const { flowerColors } = await importFresh('frontend/Games/Valley/model-colors.js');
const meadow = await importFresh('frontend/Games/Valley/meadow.js');
const { WORLD, heightAt } = await importFresh('frontend/Games/Valley/terrain.js');
const { parseGlb } = await importFresh('frontend/Games/Valley/glb-reader.js');

const close = (a, b, tolerance = 1e-6) => Math.abs(a - b) <= tolerance;

console.log('== flores ==');
{
    check('tres especies, cada una con los colores de la paleta que pide', FLOWER_KINDS.length === 3
        && FLOWER_KINDS.every((k) => ['petal', 'petalTip', 'center'].every((part) => /^flor/.test(k[part]))));
    FLOWER_KINDS.forEach((kind, i) => {
        const { mesh, extras } = flowerModel(i, 81 + i);
        const { positions, normals, data, indices } = mesh;
        const vertices = positions.length / 3;
        let lowest = Infinity, highest = 0, widest = 0;
        for (let v = 0; v < vertices; v++) {
            lowest = Math.min(lowest, positions[3 * v + 1]);
            highest = Math.max(highest, positions[3 * v + 1]);
            widest = Math.max(widest, Math.hypot(positions[3 * v], positions[3 * v + 2]));
        }
        const parts = new Set(Array.from({ length: vertices }, (_, v) => data[4 * v + 1]));
        check(`${kind.name}: una mata de flor (de 20 a 70 cm de alto y menos de 25 cm de ancho)`,
            highest > 0.2 && highest < 0.7 && widest < 0.25, `${highest.toFixed(2)} × ${widest.toFixed(2)}`);
        check('  nace en el suelo, sin hundirse', lowest > -0.005 && lowest < 0.01, lowest.toFixed(4));
        check('  con tallo y pétalos', parts.has(PART.stem) && parts.has(PART.petal));
        check('  pocos triángulos (menos de 400: van por cientos)', indices.length / 3 < 400, `${indices.length / 3}`);
        check('  índices dentro de la malla y normales hacia arriba', indices.every((n) => n < vertices)
            && Array.from({ length: vertices }, (_, v) => normals[3 * v + 1]).every((y) => y > 0));
        check('  extras: su nombre, sus colores y su alto', extras.name === kind.name && extras.petal === kind.petal && close(extras.height, highest, 0.001));
    });
    const a = flowerModel(0, 81).mesh.positions, b = flowerModel(0, 81).mesh.positions;
    check('misma especie y semilla, misma mata', a.length === b.length && a.every((v, i) => v === b[i]));
}

console.log('== colores de las flores ==');
{
    const palette = {
        pastoVerde: { r: 0.4, g: 0.5, b: 0.2 }, flor: { r: 0.6, g: 0.5, b: 0.8 },
        florClara: { r: 0.9, g: 0.9, b: 0.8 }, florCentro: { r: 0.9, g: 0.6, b: 0.2 },
    };
    const kind = { petal: 'flor', petalTip: 'florClara', center: 'florCentro' };
    const data = new Uint8Array([
        255, PART.stem, 255, 255, // punta del tallo, al sol
        255, PART.petal, 0, 255, // base del pétalo
        255, PART.petal, 255, 255, // punta del pétalo
        255, PART.center, 0, 255, // centro
        0, PART.center, 0, 255, // centro tapado
    ]);
    const c = flowerColors(data, palette, kind);
    check('el tallo, del verde del pasto (algo más claro en la punta)', close(c[1], 0.5 * 1.1));
    check('el pétalo va del color de su base, algo oscurecido, al de su punta', close(c[6], 0.8 * 0.8) && close(c[10], 0.8));
    check('el centro, de su color', close(c[12], 0.9) && close(c[13], 0.6));
    check('  la oclusión oscurece hasta el suelo de siempre (0,3)', close(c[16], 0.9 * 0.3));
}

console.log('== piedrecitas ==');
{
    const recipe = pebbleRecipe(71);
    const rock = buildRock(recipe, 0.035, { occlusionRays: 8 });
    check('un grupo de unos 0,3 a 0,8 m de ancho y bajo (menos de 25 cm)', rock.extras.footprint > 0.15 && rock.extras.footprint < 0.4
        && rock.extras.height < 0.25, JSON.stringify(rock.extras));
    check('  menos de 1 000 triángulos', rock.indices.length / 3 < 1000, `${rock.indices.length / 3}`);
    const tones = new Set();
    for (let v = 0; v < rock.data.length; v += 4) tones.add(rock.data[v + 1]);
    check('  cada canto con su tono (al menos tres tonos distintos)', tones.size >= 3, `${tones.size}`);
    check('  roca en el centro a ras de suelo y aire encima', recipe.density(0, 0.02, 0) < 0 && recipe.density(0, 0.3, 0) > 0);
}

console.log('== dónde van ==');
{
    const options = { flowersPerCell: 40, pebblesPerCell: 24 };
    const one = meadow.meadowCell(3, -5, options), again = meadow.meadowCell(3, -5, options);
    check('misma celda, mismo resultado', JSON.stringify(one) === JSON.stringify(again));
    check('  cada cosa dentro de su celda', [...one.flowers, ...one.pebbles].every((t) => t.x >= 24 && t.x < 32 && t.z >= -40 && t.z < -32));

    let flowers = [], pebbles = [];
    for (let cx = -20; cx < 20; cx++) {
        for (let cz = -20; cz < 20; cz++) {
            const cell = meadow.meadowCell(cx, cz, options);
            flowers.push(...cell.flowers);
            pebbles.push(...cell.pebbles);
        }
    }
    check('hay flores y piedrecitas', flowers.length > 100 && pebbles.length > 100, `${flowers.length} y ${pebbles.length}`);
    check('  las flores, fuera del agua y de su orilla mojada', flowers.every((f) => f.y >= WORLD.waterLevel + 0.6));
    check('  las piedrecitas, como mucho en lo poco hondo', pebbles.every((p) => p.y >= WORLD.waterLevel - 0.4));
    check('  y a la altura del suelo', [...flowers, ...pebbles].every((t) => close(t.y, heightAt(t.x, t.z))));
    check('  de las tres especies y los cuatro grupos', new Set(flowers.map((f) => f.kind)).size === meadow.FLOWER_KINDS
        && new Set(pebbles.map((p) => p.kind)).size === meadow.PEBBLE_KINDS);
    check('las flores crecen en manchas: ninguna donde la mancha no llega', flowers.every((f) => meadow.flowerChance(f.x, f.z) > 0));
    const shore = pebbles.filter((p) => p.y < WORLD.waterLevel + 1).length / pebbles.length;
    const shoreArea = (() => {
        let near = 0, total = 0;
        for (let x = -160; x < 160; x += 4) for (let z = -160; z < 160; z += 4) {
            const y = heightAt(x, z);
            if (y < WORLD.waterLevel - 0.4) continue;
            total++;
            if (y < WORLD.waterLevel + 1) near++;
        }
        return near / total;
    })();
    check('las piedrecitas se juntan en la orilla (más que su parte del terreno)', shore > 2 * shoreArea, `${shore.toFixed(2)} contra ${shoreArea.toFixed(2)}`);
    const spire = { x: 0, z: 0, radius: 10 };
    check('  y al pie de las agujas', meadow.pebbleChance(13, 20, 0, [spire]) > meadow.pebbleChance(40, 20, 0, [spire]));
    check('  y nada dentro de una aguja', meadow.meadowCell(0, 0, { ...options, spireList: [{ x: 4, z: 4, radius: 20 }] }).pebbles.length === 0);
}

console.log('== meadow.glb del repositorio ==');
{
    const buffer = readFileSync(path.join(ROOT, 'frontend/Games/Valley/assets/meadow.glb'));
    const meshes = parseGlb(buffer.buffer.slice(buffer.byteOffset, buffer.byteOffset + buffer.byteLength));
    const names = Object.keys(meshes).sort();
    check('tres flores y cuatro grupos de piedras', names.join() === 'flower-0,flower-1,flower-2,pebbles-0,pebbles-1,pebbles-2,pebbles-3');
    check('  cada flor dice sus colores', names.filter((n) => n.startsWith('flower')).every((n) => meshes[n].material === 'flor' && meshes[n].extras.petal));
    check('  las piedras, de roca', names.filter((n) => n.startsWith('pebbles')).every((n) => meshes[n].material === 'roca'));
}

finish();
