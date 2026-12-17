// Lo que "Mi semana" calcula sobre la semana de la API (frontend/Planning/Week/week-model.js): funciones puras.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/week-model.test.mjs`.
import { check, finish, importFresh } from './support/harness.mjs';

const m = await importFresh('frontend/Planning/Week/week-model.js');

const act = (id, title, start = null, end = null) => ({ id, title, notes: null, start, end, color: 'blue', done: false, templateId: null });
const days = dates => dates.map(date => ({ date, templates: [], activities: [] }));
const DATES = ['2026-12-13', '2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19'];

function sampleWeek() {
    const week = { start: '2026-12-13', carriedOver: [act('fiesta', 'Fiesta', '22:00', '02:00')], days: days(DATES) };
    week.days[0].activities = [act('desayuno', 'Desayunar', '01:00', '03:00')];
    week.days[2].activities = [act('dormir', 'Dormir', '23:00', '07:00')];
    week.days[3].activities = [act('correr', 'Correr', '06:30', '07:30'), act('pan', 'Comprar pan')];
    return week;
}

console.log('== El día elegido ==');
{
    const week = sampleWeek();
    check('un día de la semana se encuentra', m.dayIn(week, '2026-12-16') === week.days[3]);
    check('uno de otra semana, o sin semana cargada, no', m.dayIn(week, '2026-12-20') === null && m.dayIn(null, '2026-12-16') === null);

    const sunday = m.layoutOfDay(week, '2026-12-13');
    check('el domingo pinta lo que sigue del sábado anterior (carriedOver)',
        sunday.blocks.some(b => b.activity.id === 'fiesta' && b.part === 'continuation' && b.bottom === 120), JSON.stringify(sunday.blocks.map(b => [b.activity.id, b.part])));
    check('y avisa del cruce con lo del domingo', sunday.blocks.find(b => b.activity.id === 'desayuno').overlaps.length === 1);

    const wednesday = m.layoutOfDay(week, '2026-12-16');
    check('otro día pinta lo que sigue del día anterior',
        wednesday.blocks.some(b => b.activity.id === 'dormir' && b.part === 'continuation'), JSON.stringify(wednesday.blocks.map(b => [b.activity.id, b.part])));
    check('las que no tienen hora van aparte', wednesday.untimed.length === 1 && wednesday.untimed[0].id === 'pan');
    check('un día que no está en la semana no pinta nada', JSON.stringify(m.layoutOfDay(week, '2026-12-25')) === '{"untimed":[],"blocks":[]}');
}

console.log('== Cambiar un día tras una respuesta ==');
{
    const week = sampleWeek();
    const changed = { date: '2026-12-16', templates: [], activities: [act('leer', 'Leer', '20:00', '21:00')] };
    const after = m.withDay(week, changed);
    check('sustituye ese día y deja los demás', after.days[3] === changed && after.days[2] === week.days[2] && after.carriedOver === week.carriedOver);
    check('sin tocar la semana de antes', week.days[3].activities[0].id === 'correr');

    const saturdayBefore = { date: '2026-12-12', templates: [], activities: [
        { ...act('fiesta', 'Fiesta', '22:00', '02:00'), done: true }, act('cena', 'Cena', '21:00', '00:00'), act('lista', 'Lista'), act('siesta', 'Siesta', '15:00', '16:00'),
    ] };
    const carried = m.withDay(week, saturdayBefore);
    check('el sábado anterior cambia carriedOver, solo con las que siguen el domingo',
        JSON.stringify(carried.carriedOver.map(a => [a.id, a.done])) === '[["fiesta",true]]', JSON.stringify(carried.carriedOver));
    check('un día de otra semana no cambia nada', m.withDay(week, { date: '2026-12-20', templates: [], activities: [] }) === week);
}

console.log('== Bloques ==');
{
    check('la actividad de una continuación es del día anterior', m.dateOfBlock({ part: 'continuation' }, '2026-12-13') === '2026-12-12');
    check('la de las demás partes, de ese día', m.dateOfBlock({ part: 'first' }, '2026-12-13') === '2026-12-13' && m.dateOfBlock({ part: 'whole' }, '2026-12-13') === '2026-12-13');

    const with_ = (...titles) => ({ overlaps: titles.map(title => ({ activity: { title }, part: 'whole' })) });
    check('sin cruces no hay aviso', m.overlapNotice(with_()) === null);
    check('con una', m.overlapNotice(with_('Desayunar')) === 'Se cruza con Desayunar');
    check('con dos', m.overlapNotice(with_('Desayunar', 'Leer')) === 'Se cruza con Desayunar y Leer');
    check('con tres', m.overlapNotice(with_('A', 'B', 'C')) === 'Se cruza con A, B y C');
    check('un nombre repetido sale una vez', m.overlapNotice(with_('Leer', 'Leer')) === 'Se cruza con Leer');
}

console.log('== Clic en un hueco ==');
{
    const at = (hours, minutes) => (hours * 60 + minutes) / 1440;
    const slot = fraction => JSON.stringify(m.slotAt(fraction));
    check('arriba del todo, a las 00:00', slot(0) === '{"start":"00:00","end":"01:00"}');
    check('a las 09:50 cuenta la media hora en la que cae: 09:30', slot(at(9, 50)) === '{"start":"09:30","end":"10:30"}', slot(at(9, 50)));
    check('a las 09:30 justas, 09:30', slot(at(9, 30)) === '{"start":"09:30","end":"10:30"}');
    check('a las 23:10, hasta la medianoche que cierra el día', slot(at(23, 10)) === '{"start":"23:00","end":"00:00"}');
    check('a las 23:40, hasta el día siguiente', slot(at(23, 40)) === '{"start":"23:30","end":"00:30"}');
    check('abajo del todo, la última media hora', slot(1) === '{"start":"23:30","end":"00:30"}');
    check('fuera por arriba, las 00:00', slot(-0.1) === '{"start":"00:00","end":"01:00"}');
    check('minutos a hora', m.timeOf(570) === '09:30' && m.timeOf(0) === '00:00');
}

console.log('== La recién creada ==');
{
    check('es la que no estaba', m.addedActivityId([act('a', 'A')], [act('a', 'A'), act('b', 'B')]) === 'b');
    check('si no hay ninguna nueva, null', m.addedActivityId([act('a', 'A')], [act('a', 'A')]) === null);
}

finish();
