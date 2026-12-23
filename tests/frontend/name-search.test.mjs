// El buscador por nombre que comparten "Mis ejercicios", "Mis rutinas" y "Mis plantillas" (frontend/shared/name-search.js).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/name-search.test.mjs`. No necesita navegador de mentira.
import { check, finish, importFresh } from './support/harness.mjs';

const { comparable, searchByName } = await importFresh('frontend/shared/name-search.js');
const WORDS = { one: 'rutina', many: 'rutinas', none: 'Ninguna rutina' };
const names = r => r.shown.map(i => i.name);

console.log('== comparable ==');
check('quita acentos y pasa a minúsculas', comparable('Curl de BÍCEPS') === 'curl de biceps', comparable('Curl de BÍCEPS'));
check('  también la diéresis y la ñ (queda la n)', comparable('Pingüino Peña') === 'pinguino pena', comparable('Pingüino Peña'));
check('  lo que no es texto se convierte (no rompe)', comparable(42) === '42');

console.log('== searchByName ==');
const ITEMS = [{ name: 'Torso' }, { name: 'Pierna y glúteo' }, { name: 'Torso B' }, { name: null }, {}];
{
    const r = searchByName(ITEMS, '', WORDS);
    check('sin buscar: todos, en el mismo orden', r.shown === ITEMS);
    check('  contador con el total', r.count === '5 rutinas', r.count);
}
{
    const r = searchByName(ITEMS, '  torso ', WORDS);
    check('el texto contenido en el nombre, sin mayúsculas ni espacios a los lados', JSON.stringify(names(r)) === '["Torso","Torso B"]', JSON.stringify(names(r)));
    check('  contador "cuántos de cuántos"', r.count === '2 de 5', r.count);
}
{
    const r = searchByName(ITEMS, 'GLUTEO', WORDS);
    check('sin acentos encuentra con acentos', JSON.stringify(names(r)) === '["Pierna y glúteo"]', JSON.stringify(names(r)));
}
{
    const r = searchByName(ITEMS, ' remo <b> ', WORDS);
    check('sin coincidencias: nada, "0 de 5" y el aviso con lo escrito sin espacios', r.shown.length === 0 && r.count === '0 de 5' && r.noMatch === 'Ninguna rutina coincide con «remo <b>».', r.noMatch);
}
{
    const r = searchByName([{ name: 'Torso' }], '', WORDS);
    check('con uno solo, el contador en singular', r.count === '1 rutina', r.count);
    check('con ninguno, en plural', searchByName([], '', WORDS).count === '0 rutinas');
}
{
    const r = searchByName(ITEMS, 'a', WORDS);
    check('un nombre que falta o no es texto no rompe ni coincide', JSON.stringify(names(r)) === '["Pierna y glúteo"]', JSON.stringify(names(r)));
}

finish();
