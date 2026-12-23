// Dónde van las matas de pasto (frontend/Games/Valley/grass.js) y los ajustes por dispositivo (quality.js).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-grass.test.mjs`.
import { check, finish, importFresh } from './support/harness.mjs';

const { GRASS_CELL, grassCell, cellsAround, cellOf } = await importFresh('frontend/Games/Valley/grass.js');
const { qualityFor } = await importFresh('frontend/Games/Valley/quality.js');
const { spires } = await importFresh('frontend/Games/Valley/layout.js');
const { riverCenterX } = await importFresh('frontend/Games/Valley/river.js');
const { WORLD, heightAt, slopeAt } = await importFresh('frontend/Games/Valley/terrain.js');

const spireList = spires();
const options = { perCell: 110, spireList };

console.log('== matas de una celda ==');
{
    const tufts = grassCell(3, -5, options);
    check('una celda de pradera tiene matas', tufts.length > 0, String(tufts.length));
    check('  ninguna pasa de las candidatas', tufts.length <= options.perCell);
    check('  todas dentro de su celda',
        tufts.every((t) => t.x >= 3 * GRASS_CELL && t.x < 4 * GRASS_CELL && t.z >= -5 * GRASS_CELL && t.z < -4 * GRASS_CELL));
    check('  apoyadas en el suelo', tufts.every((t) => t.y === heightAt(t.x, t.z)));
    check('  con escala, giro y tono en rango',
        tufts.every((t) => t.scale >= 0.7 && t.scale <= 1.3 && t.rotation >= 0 && t.rotation < Math.PI * 2 && t.shade >= 0.85 && t.shade <= 1.1));
    check('la misma celda da siempre las mismas matas', JSON.stringify(grassCell(3, -5, options)) === JSON.stringify(tufts));
    grassCell(10, 10, options); // pedir otra en medio no cambia nada
    check('  aunque se pidan otras antes', JSON.stringify(grassCell(3, -5, options)) === JSON.stringify(tufts));
    check('celdas distintas, matas distintas', JSON.stringify(grassCell(4, -5, options)) !== JSON.stringify(tufts));
}
{
    // Todas las celdas de una franja que cruza el río y una aguja.
    const all = [];
    for (let cx = -12; cx <= 12; cx++) for (let cz = -2; cz <= 2; cz++) all.push(...grassCell(cx, cz, options));
    check('ninguna mata en el agua ni en la orilla mojada', all.every((t) => t.y >= WORLD.waterLevel + 0.5));
    check('ninguna en una ladera empinada', all.every((t) => slopeAt(t.x, t.z) <= 0.55));
    check('ninguna dentro de una aguja', all.every((t) => spireList.every((s) => Math.hypot(s.x - t.x, s.z - t.z) >= s.radius + 1)));
    const riverCell = cellOf(riverCenterX(0), 0);
    const inRiver = grassCell(riverCell[0], riverCell[1], options).filter((t) => Math.abs(t.x - riverCenterX(t.z)) < 1);
    check('en el centro del río no crece', inRiver.length === 0);
}

console.log('== celdas cercanas ==');
{
    check('cellOf: la celda de un punto', JSON.stringify(cellOf(9, -1)) === JSON.stringify([1, -1]));
    const cells = cellsAround(4, 4, 10);
    const has = (cx, cz) => cells.some(([x, z]) => x === cx && z === cz);
    check('incluye la celda del centro', has(0, 0));
    check('  y las vecinas a menos del radio', has(1, 0) && has(-1, 0) && has(0, 1) && has(0, -1));
    check('  pero no las esquinas que el círculo no toca', !has(2, 2) && !has(-2, -2));
    check('  ni celdas repetidas', new Set(cells.map((c) => c.join(','))).size === cells.length);
    const edge = cellsAround(WORLD.size / 2 - 1, 0, 30);
    check('no se sale del mundo', edge.every(([cx]) => cx * GRASS_CELL < WORLD.size / 2));
}

console.log('== calidad ==');
{
    const desktop = qualityFor({ isMobile: false });
    const mobile = qualityFor({ isMobile: true });
    check('el móvil tiene sombras más pequeñas y menos cascadas',
        mobile.shadowMapSize < desktop.shadowMapSize && mobile.shadowCascades < desktop.shadowCascades);
    check('  menos pasto, en menos radio', mobile.grassPerCell < desktop.grassPerCell && mobile.grassRadius < desktop.grassRadius);
    check('  pinos detallados en menos radio', mobile.pineRadius < desktop.pineRadius && mobile.pineRadius > 0);
    check('  menos pasos en los rayos de luz', mobile.godRaySamples < desktop.godRaySamples && mobile.godRaySamples >= 8);
    check('  menos flores y piedrecitas', mobile.flowersPerCell < desktop.flowersPerCell && mobile.pebblesPerCell < desktop.pebblesPerCell
        && mobile.flowersPerCell > 0 && mobile.pebblesPerCell > 0);
    check('  y FXAA en vez de MSAA (una sola muestra)', mobile.msaaSamples === 1 && desktop.msaaSamples > 1);
    check('los ajustes no se pueden cambiar por accidente', Object.isFrozen(desktop) && Object.isFrozen(mobile));
}

finish();
