// Dónde va cada cosa en el valle (frontend/Games/Valley/layout.js): el punto de partida, las agujas con sus cristales, los
// pinos y las piedras. Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-layout.test.mjs`.
import { check, finish, importFresh } from './support/harness.mjs';

const { spawnPoint, spires, trees, boulders } = await importFresh('frontend/Games/Valley/layout.js');
const { distanceToRiver, riverHalfWidth } = await importFresh('frontend/Games/Valley/river.js');
const { WORLD, heightAt } = await importFresh('frontend/Games/Valley/terrain.js');

const spawn = spawnPoint();
const spireList = spires();
const treeList = trees({ spireList });
const boulderList = boulders({ spireList });
const distance = (a, b) => Math.hypot(a.x - b.x, a.z - b.z);

console.log('== punto de partida ==');
check('al sur del valle y sobre el agua', spawn.z < 0 && spawn.y > WORLD.waterLevel + 1, JSON.stringify(spawn));
check('  fuera del río', distanceToRiver(spawn.x, spawn.z) > riverHalfWidth(spawn.z));
check('  su y es la altura del suelo', spawn.y === heightAt(spawn.x, spawn.z));

console.log('== agujas ==');
check('salen las seis', spireList.length === 6, String(spireList.length));
check('todas río arriba (al norte del inicio, donde mira la primera vista)', spireList.every((s) => s.z > spawn.z + 30));
check('ninguna toca el río', spireList.every((s) => distanceToRiver(s.x, s.z) > riverHalfWidth(s.z) + s.radius));
check('separadas entre sí al menos 55 m', spireList.every((a, i) => spireList.every((b, j) => i === j || distance(a, b) >= 55)));
check('dentro del mundo, sin subir a las montañas del borde', spireList.every((s) => Math.abs(s.x) < WORLD.size * 0.35 && Math.abs(s.z) < WORLD.size * 0.35));
check('a los dos lados del río', spireList.some((s) => s.x > 0) && spireList.some((s) => s.x < 0));
check('con roca y cristal de altura razonable', spireList.every((s) => s.rockHeight >= 22 && s.rockHeight <= 40 && s.crystalHeight >= 24 && s.crystalHeight <= 46));
check('es determinista: otra llamada da lo mismo', JSON.stringify(spires()) === JSON.stringify(spireList));
check('  otra semilla da otro valle', JSON.stringify(spires({ seed: 1 })) !== JSON.stringify(spireList));

console.log('== pinos ==');
check('hay bosque (más de 200 pinos)', treeList.length > 200, String(treeList.length));
check('ninguno en el agua ni en la orilla', treeList.every((t) => distanceToRiver(t.x, t.z) > riverHalfWidth(t.z) + 2));
check('ninguno sobre el agua', treeList.every((t) => t.y > WORLD.waterLevel));
check('ninguno dentro de una aguja', treeList.every((t) => spireList.every((s) => distance(t, s) > s.radius + 2)));
check('ninguno tapa el punto de partida (18 m despejados)', treeList.every((t) => distance(t, spawn) >= 18));
check('se apoyan en el suelo', treeList.every((t) => t.y === heightAt(t.x, t.z)));
check('es determinista', JSON.stringify(trees({ spireList })) === JSON.stringify(treeList));

console.log('== piedras ==');
check('salen las setenta', boulderList.length === 70, String(boulderList.length));
check('algunas asoman del río', boulderList.some((b) => distanceToRiver(b.x, b.z) < riverHalfWidth(b.z)));
check('ninguna dentro de una aguja', boulderList.every((b) => spireList.every((s) => distance(b, s) > s.radius + b.size)));
check('se apoyan en el suelo', boulderList.every((b) => b.y === heightAt(b.x, b.z)));

finish();
