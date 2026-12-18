// La colocación de los bloques de "Mi semana": funciones puras, sin navegador de mentira.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/day-layout.test.mjs`.
import { check, finish, importFresh } from './support/harness.mjs';

const { layoutDay, layoutWeek, minutesOf, MIN_BLOCK_MINUTES } = await importFresh('frontend/Planning/shared/day-layout.js');

let ids = 0;
const act = (title, start = null, end = null) => ({ id: `id-${String(++ids).padStart(3, '0')}`, title, start, end, color: 'blue', notes: null, done: false, templateId: null });
const show = blocks => blocks.map(b => `${b.activity.title}:${b.part}:${b.top}-${b.bottom}:${b.column}/${b.columns}`);
const named = (blocks, title) => blocks.find(b => b.activity.title === title);
const crossesWith = (blocks, title) => named(blocks, title).overlaps.map(o => `${o.activity.title}:${o.part}`);
const stacks = blocks => blocks.map(b => `${b.activity.title}:${b.stack}`).join();
const mobile = blocks => blocks.map(b => `${b.activity.title}:${Math.round(b.pushedTop * 100) / 100}:${b.cascade}`).join();

// Minutos
check('minutesOf: "00:00" es 0, "09:30" es 570, "23:59" es 1439', [minutesOf('00:00'), minutesOf('09:30'), minutesOf('23:59')].join() === '0,570,1439');

// Un día sin cruces
{
    const { untimed, blocks } = layoutDay([act('Comer', '14:00', '15:00'), act('Comprar pan'), act('Trabajar', '09:00', '14:00'), act('Agua')]);
    check('las que no tienen hora van aparte, por título', untimed.map(a => a.title).join() === 'Agua,Comprar pan');
    check('las que tienen hora, por inicio y a todo el ancho', show(blocks).join() === 'Trabajar:whole:540-840:0/1,Comer:whole:840-900:0/1', show(blocks).join());
    check('09:00-14:00 y 14:00-15:00 no se cruzan: se tocan', blocks.every(b => b.overlaps.length === 0));
}

// Medianoche
{
    const { blocks } = layoutDay([act('Cenar', '21:00', '00:00'), act('Dormir', '23:00', '07:00')]);
    check('un fin "00:00" llega al final del día (1440), no al principio', named(blocks, 'Cenar').bottom === 1440 && named(blocks, 'Cenar').part === 'whole');
    check('23:00-07:00 se pinta en su día hasta las 24:00, como primera parte', show([named(blocks, 'Dormir')]).join() === 'Dormir:first:1380-1440:1/2', show(blocks).join());
    check('  y se cruza con la cena, que también llega a medianoche', crossesWith(blocks, 'Dormir').join() === 'Cenar:whole');
}
{
    const sleep = act('Dormir', '23:00', '07:00');
    const { blocks } = layoutDay([act('Correr', '06:30', '07:30'), act('Desayunar', '07:00', '07:30')], [sleep, act('Cenar', '21:00', '00:00'), act('Leer', '20:00', '21:00'), act('Pan')]);
    check('del día anterior solo sigue lo que pasa de medianoche', blocks.filter(b => b.part === 'continuation').map(b => b.activity.title).join() === 'Dormir');
    check('  la segunda parte va de 00:00 a su fin, y es la misma actividad', show([named(blocks, 'Dormir')]).join() === 'Dormir:continuation:0-420:0/2' && named(blocks, 'Dormir').activity === sleep);
    check('  se cruza con correr, y el aviso de correr dice que viene del día anterior', crossesWith(blocks, 'Correr').join() === 'Dormir:continuation,Desayunar:whole' && crossesWith(blocks, 'Dormir').join() === 'Correr:whole', crossesWith(blocks, 'Correr').join());
    check('  desayunar empieza cuando acaba dormir: solo se cruza con correr', crossesWith(blocks, 'Desayunar').join() === 'Correr:whole');
    check('  dormir libera su columna a las 07:00 y desayunar la reutiliza', named(blocks, 'Desayunar').column === 0 && named(blocks, 'Correr').column === 1);
}

// Cruces y columnas
check('el alto mínimo son 41.25 minutos: 4.4rem de 6.4rem por hora', MIN_BLOCK_MINUTES === 41.25);
{
    const { blocks } = layoutDay([act('A', '09:00', '12:00'), act('B', '10:00', '11:00'), act('C', '10:30', '11:30'), act('D', '11:00', '13:00'), act('E', '15:00', '16:00')]);
    check('cada una toma la primera columna libre del grupo', show(blocks).join() === 'A:whole:540-720:0/3,B:whole:600-660:1/3,C:whole:630-690:2/3,D:whole:660-780:1/3,E:whole:900-960:0/1', show(blocks).join());
    check('todas las del grupo tienen el mismo ancho, aunque D solo choque con dos', ['A', 'B', 'C', 'D'].every(t => named(blocks, t).columns === 3));
    check('los avisos nombran a todas las que se cruzan, y solo a esas', crossesWith(blocks, 'A').join() === 'B:whole,C:whole,D:whole'
        && crossesWith(blocks, 'B').join() === 'A:whole,C:whole' && crossesWith(blocks, 'D').join() === 'A:whole,C:whole' && named(blocks, 'E').overlaps.length === 0);
}
{
    const { blocks } = layoutDay([act('Reunión', '09:00', '11:00'), act('Llamada', '10:00', '11:00'), act('Comer', '11:00', '12:00')]);
    check('la que empieza justo al acabar un grupo empieza otro, a todo el ancho', show([named(blocks, 'Comer')]).join() === 'Comer:whole:660-720:0/1', show(blocks).join());
}
{
    const { blocks } = layoutDay([act('Corta', '09:00', '09:30'), act('Larga', '09:00', '11:00'), act('Bis', '09:00', '09:30')]);
    check('a igual inicio, la más larga a la izquierda; después por título', show(blocks).join() === 'Larga:whole:540-660:0/3,Bis:whole:540-570:1/3,Corta:whole:540-570:2/3', show(blocks).join());
}
{
    const same = [act('Misma', '09:00', '10:00'), act('Misma', '09:00', '10:00')];
    const { blocks } = layoutDay([same[1], same[0]]);
    check('dos iguales se ordenan por id y se avisan entre sí', blocks.map(b => b.activity.id).join() === same.map(a => a.id).join() && blocks.every(b => b.overlaps.length === 1));
}
{
    const { blocks } = layoutDay([act('Trabajar', '09:00', '14:00'), act('Reunión', '10:00', '11:00'), act('Llamada', '10:30', '10:40')]);
    check('apilado: queda encima la que empieza más tarde', stacks(blocks) === 'Trabajar:1,Reunión:2,Llamada:3', stacks(blocks));
}
{
    const { blocks } = layoutDay([act('Corta', '09:00', '09:30'), act('Larga', '09:00', '11:00'), act('Media', '09:00', '10:00')]);
    check('apilado: a igual inicio, la más corta encima', stacks(blocks) === 'Larga:1,Media:2,Corta:3', stacks(blocks));
}
{
    const { blocks } = layoutDay([act('Correr', '06:30', '07:30')], [act('Dormir', '23:00', '07:00')]);
    check('apilado: la continuación del día anterior empieza a las 00:00 y queda debajo', stacks(blocks) === 'Dormir:1,Correr:2', stacks(blocks));
}
{
    // Reunión corta (10:00-10:10) no se cruza con Café, pero con su alto mínimo le tapa el principio: Café debe quedar encima
    const { blocks } = layoutDay([act('Trabajar', '09:00', '10:10'), act('Reunión corta', '10:00', '10:10'), act('Café', '10:10', '10:30')]);
    check('apilado: cuenta en todo el día, también entre las que no se cruzan', stacks(blocks) === 'Trabajar:1,Reunión corta:2,Café:3', stacks(blocks));
}

// Las que solo se tocan por el alto mínimo
{
    const { blocks } = layoutDay([act('Pagar luz', '17:00', '17:10'), act('Cocinar', '17:10', '18:00')]);
    check('ordenador: la de diez minutos y la siguiente van lado a lado, como si se cruzaran', show(blocks).join() === 'Pagar luz:whole:1020-1030:0/2,Cocinar:whole:1030-1080:1/2', show(blocks).join());
    check('  pero no se avisan: por su hora no se cruzan', blocks.every(b => b.overlaps.length === 0));
    check('móvil: no van en cascada; la siguiente baja hasta donde acaba la corta en pantalla (17:41)', mobile(blocks) === 'Pagar luz:1020:0,Cocinar:1061.25:0', mobile(blocks));
}
{
    const { blocks } = layoutDay([act('Pagar luz', '17:00', '17:10'), act('Cocinar', '17:10', '17:30'), act('Cenar', '18:00', '19:00')]);
    check('móvil: la empujada mide el alto mínimo desde donde baja, y empuja a su vez a la siguiente', mobile(blocks) === 'Pagar luz:1020:0,Cocinar:1061.25:0,Cenar:1102.5:0', mobile(blocks));
}
{
    const { blocks } = layoutDay([act('Pagar luz', '17:00', '17:10'), act('Cenar', '18:00', '19:00')]);
    check('lo que empieza después del alto mínimo de la otra no se mueve, ni en el móvil ni en el ordenador', mobile(blocks) === 'Pagar luz:1020:0,Cenar:1080:0' && blocks.every(b => b.columns === 1), mobile(blocks));
}
{
    // Trabajar se cruza de verdad con las dos; Reunión corta y Café solo se tocan por el alto mínimo
    const { blocks } = layoutDay([act('Trabajar', '09:00', '14:00'), act('Reunión corta', '10:00', '10:10'), act('Café', '10:10', '10:30')]);
    check('ordenador: tres columnas, porque Café no puede ir donde Reunión corta sigue en pantalla', show(blocks).join() === 'Trabajar:whole:540-840:0/3,Reunión corta:whole:600-610:1/3,Café:whole:610-630:2/3', show(blocks).join());
    check('móvil: cascada solo por los cruces de verdad, y Café baja bajo Reunión corta en la misma columna', mobile(blocks) === 'Trabajar:540:0,Reunión corta:600:1,Café:641.25:1', mobile(blocks));
    check('  los avisos siguen siendo solo los cruces de verdad', crossesWith(blocks, 'Café').join() === 'Trabajar:whole' && crossesWith(blocks, 'Reunión corta').join() === 'Trabajar:whole');
}
{
    const { blocks } = layoutDay([act('Estudiar', '09:00', '11:00'), act('Llamada', '09:30', '10:30'), act('Revisar correo', '10:00', '11:30')]);
    check('móvil: tres que se cruzan van en cascada, en su hora', mobile(blocks) === 'Estudiar:540:0,Llamada:570:1,Revisar correo:600:2', mobile(blocks));
}
{
    const day = [act('Uno', '09:00', '10:00'), act('Dos', '09:30', '10:30')];
    const before = JSON.stringify(day);
    layoutDay(day);
    check('no cambia las actividades que recibe', JSON.stringify(day) === before);
}

// La semana
{
    const days = ['2026-12-13', '2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19']
        .map(date => ({ date, templates: [], activities: [] }));
    days[0].activities = [act('Domingo tarde', '22:00', '02:00')];
    days[6].activities = [act('Fiesta', '23:00', '03:00')];
    const week = { start: '2026-12-13', carriedOver: [act('Sábado anterior', '23:30', '01:00')], days };
    const laid = layoutWeek(week);
    check('siete días, con su fecha', laid.length === 7 && laid.map(d => d.date).join() === days.map(d => d.date).join());
    check('el domingo recibe lo que sigue del sábado anterior', show(laid[0].blocks).join() === 'Sábado anterior:continuation:0-60:0/1,Domingo tarde:first:1320-1440:0/1', show(laid[0].blocks).join());
    check('el lunes, lo que sigue del domingo', show(laid[1].blocks).join() === 'Domingo tarde:continuation:0-120:0/1');
    check('lo del sábado de esta semana no vuelve al domingo de esta', laid[6].blocks.length === 1 && !laid[0].blocks.some(b => b.activity.title === 'Fiesta'));
}

finish();
