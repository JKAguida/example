// El relieve del valle (frontend/Games/Valley/noise.js, river.js y terrain.js): el ruido, el trazado del río y la altura
// del suelo, de la que salen la malla y, más adelante, la colisión.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-terrain.test.mjs`. No necesita navegador.
import { check, finish, importFresh } from './support/harness.mjs';

const { hash2, valueNoise, fbm, smoothstep, seededRandom } = await importFresh('frontend/Games/Valley/noise.js');
const { riverCenterX, riverHalfWidth, distanceToRiver, isInRiver } = await importFresh('frontend/Games/Valley/river.js');
const { WORLD, heightAt, isUnderwater, slopeAt } = await importFresh('frontend/Games/Valley/terrain.js');

/** Puntos repartidos por todo el mundo, en una rejilla de `step` metros. */
function grid(step) {
    const points = [];
    const half = WORLD.size / 2;
    for (let x = -half; x <= half; x += step) for (let z = -half; z <= half; z += step) points.push([x, z]);
    return points;
}

console.log('== noise ==');
{
    const values = grid(7).map(([x, z]) => valueNoise(x * 0.37, z * 0.37, 5));
    check('valueNoise siempre en [0, 1)', values.every((v) => v >= 0 && v < 1));
    check('  y no es constante', Math.max(...values) - Math.min(...values) > 0.5);
    check('hash2 en [0, 1) y determinista', hash2(3, -9, 42) === hash2(3, -9, 42) && hash2(3, -9, 42) >= 0 && hash2(3, -9, 42) < 1);
    check('  otra semilla, otro valor', hash2(3, -9, 42) !== hash2(3, -9, 43));
    check('valueNoise coincide con la rejilla en los puntos enteros', valueNoise(4, 7, 1) === hash2(4, 7, 1));
    check('  y es continuo: dos puntos muy cercanos dan casi lo mismo', Math.abs(valueNoise(4.5, 7.5, 1) - valueNoise(4.5001, 7.5, 1)) < 0.001);
    check('con periodo se repite sin costura', Math.abs(valueNoise(1.3, 2.7, 9, 8) - valueNoise(9.3, 10.7, 9, 8)) < 1e-12);
    check('fbm en [0, 1)', grid(9).every(([x, z]) => { const v = fbm(x * 0.05, z * 0.05, { octaves: 4 }); return v >= 0 && v < 1; }));
    check('fbm con periodo también se repite', Math.abs(fbm(0.4, 0.9, { period: 4 }) - fbm(4.4, 4.9, { period: 4 })) < 1e-12);
    check('smoothstep: 0 antes, 1 después, 0,5 en el medio', smoothstep(0, 10, -1) === 0 && smoothstep(0, 10, 11) === 1 && smoothstep(0, 10, 5) === 0.5);
}
{
    const a = seededRandom(7), b = seededRandom(7), c = seededRandom(8);
    const sa = [a(), a(), a()], sb = [b(), b(), b()], sc = [c(), c(), c()];
    check('seededRandom: la misma semilla da la misma secuencia', JSON.stringify(sa) === JSON.stringify(sb));
    check('  otra semilla, otra secuencia', JSON.stringify(sa) !== JSON.stringify(sc));
    check('  siempre en [0, 1)', [...sa, ...sc].every((v) => v >= 0 && v < 1));
}

console.log('== río ==');
{
    const zs = grid(10).map(([, z]) => z);
    check('el centro del río queda dentro del mundo', zs.every((z) => Math.abs(riverCenterX(z)) < WORLD.size / 2 - 40));
    check('el agua tiene ancho en todo el recorrido', zs.every((z) => riverHalfWidth(z) > 1.5));
    check('  y es más ancha cerca del inicio (sur) que al fondo (norte)', riverHalfWidth(-150) > riverHalfWidth(150) + 2,
        `${riverHalfWidth(-150)} / ${riverHalfWidth(150)}`);
    check('el centro está dentro del río y a distancia 0', isInRiver(riverCenterX(30), 30) && distanceToRiver(riverCenterX(30), 30) === 0);
    check('  a 40 m del centro ya no', !isInRiver(riverCenterX(30) + 40, 30));
}

console.log('== terreno ==');
{
    const points = grid(4);
    const heights = points.map(([x, z]) => heightAt(x, z));
    check('heightAt da un número en todo el mundo', heights.every(Number.isFinite));
    check('  sin pozos ni picos absurdos (entre -2 y 60 m)', heights.every((h) => h > -2 && h < 60), `${Math.min(...heights)} .. ${Math.max(...heights)}`);
    check('el centro del río queda bajo el agua en todo el valle',
        points.filter(([, z]) => Math.abs(z) < WORLD.size / 2 * 0.72).every(([, z]) => isUnderwater(riverCenterX(z), z)));
    check('  y nace entre las montañas del borde (allí el lecho sube sobre el agua)', !isUnderwater(riverCenterX(198), 198));
    check('lejos del río (30 m o más) el suelo queda sobre el agua',
        points.filter(([x, z]) => distanceToRiver(x, z) > riverHalfWidth(z) + 30).every(([x, z]) => heightAt(x, z) > WORLD.waterLevel + 1));
    check('es continuo: medio metro más allá no salta más de un metro',
        points.every(([x, z]) => Math.abs(heightAt(x, z) - heightAt(x + 0.5, z)) < 1 && Math.abs(heightAt(x, z) - heightAt(x, z + 0.5)) < 1));
    check('el borde del mundo es más alto que el valle (montañas)', heightAt(195, 0) > heightAt(60, 0) + 15, `${heightAt(195, 0)} / ${heightAt(60, 0)}`);
    check('es determinista', heightAt(12.3, -45.6) === heightAt(12.3, -45.6));
    check('slopeAt: 0 o casi en el centro del lecho, positiva en la ladera',
        slopeAt(riverCenterX(0), 0) < 0.3 && slopeAt(riverCenterX(0) + riverHalfWidth(0) + 4, 0) > 0.05);
}

finish();
