// Las fechas de "Mi semana" (frontend/Planning/Week/week-dates.js): funciones puras, sin navegador de mentira.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/week-dates.test.mjs`.
// El proceso corre en la zona de México: así, una fecha sacada de UTC en lugar del reloj local se nota.
process.env.TZ = 'America/Mexico_City';
import { check, finish, importFresh } from './support/harness.mjs';

const d = await importFresh('frontend/Planning/Week/week-dates.js');

console.log('== Hoy y la hora ==');
{
    // 23:30 del 16 en México ya es el 17 en UTC.
    const lateNight = new Date(Date.UTC(2026, 11, 17, 5, 30));
    check('hoy es la fecha del reloj local, no la de UTC', d.todayLocal(lateNight) === '2026-12-16', d.todayLocal(lateNight));
    check('los minutos del día son los del reloj local', d.minutesNow(lateNight) === 23 * 60 + 30, String(d.minutesNow(lateNight)));
}

console.log('== Sumar días ==');
{
    check('cambia de mes', d.addDays('2026-11-30', 1) === '2026-12-01');
    check('cambia de año', d.addDays('2026-12-31', 1) === '2027-01-01');
    check('el 29 de febrero de un bisiesto', d.addDays('2028-02-28', 1) === '2028-02-29');
    check('hacia atrás', d.addDays('2026-03-01', -1) === '2026-02-28');
    // En Tokio la medianoche local es todavía el día anterior en UTC: mezclar fecha local y toISOString() lo notaría.
    process.env.TZ = 'Asia/Tokyo';
    check('en una zona por delante de UTC, sumar no se queda en el día anterior', d.addDays('2026-12-16', 1) === '2026-12-17' && d.weekStartOf('2026-12-16') === '2026-12-13');
    process.env.TZ = 'America/Mexico_City';
}

console.log('== Semanas ==');
{
    check('la semana del miércoles 16 empieza el domingo 13', d.weekStartOf('2026-12-16') === '2026-12-13');
    check('la del domingo empieza ese domingo', d.weekStartOf('2026-12-13') === '2026-12-13');
    check('la del sábado es la que acaba ese sábado', d.weekStartOf('2026-12-19') === '2026-12-13');
    const days = d.weekOf('2026-12-16');
    check('siete días, del domingo al sábado', days.length === 7 && days[0] === '2026-12-13' && days[6] === '2026-12-19', JSON.stringify(days));
    check('día de la semana: 0 el domingo y 6 el sábado', d.weekdayOf('2026-12-13') === 0 && d.weekdayOf('2026-12-19') === 6);
}

console.log('== Límites ==');
{
    check('no hay semana antes de la primera', d.moveWithinLimits('2000-01-08', -7) === null);
    check('a la primera sí se llega', d.moveWithinLimits('2000-01-09', -7) === '2000-01-02');
    check('no hay semana después de la última', d.moveWithinLimits('2099-12-20', 7) === null);
    check('a la última sí se llega', d.moveWithinLimits('2099-12-19', 7) === '2099-12-26');
    check('fuera de los límites no se planifica', !d.isPlannable('2000-01-01') && !d.isPlannable('2099-12-27') && d.isPlannable(d.MIN_DATE) && d.isPlannable(d.MAX_DATE));
}

console.log('== Meses ==');
{
    check('mes siguiente y anterior, cambiando de año', d.shiftMonth('2026-12', 1) === '2027-01' && d.shiftMonth('2026-01', -1) === '2025-12');
    check('el mes de una fecha', d.monthOf('2026-12-16') === '2026-12');
    const december = d.monthGrid('2026-12');
    check('diciembre de 2026: cinco semanas del 29 de noviembre al 2 de enero',
        december.length === 5 && december[0][0].date === '2026-11-29' && december[4][6].date === '2027-01-02', JSON.stringify(december.map(w => w[0].date)));
    check('los días de los meses vecinos se marcan como de fuera',
        december[0][0].inMonth === false && december[0][1].inMonth === false && december[0][2].inMonth === true && december[4][5].inMonth === false);
    const february = d.monthGrid('2026-02');
    check('febrero de 2026 empieza en domingo y cabe en cuatro semanas', february.length === 4 && february.flat().every(c => c.inMonth));
    check('solo los meses con algún día planificable', !d.monthHasPlannableDays('1999-12') && d.monthHasPlannableDays('2000-01') && d.monthHasPlannableDays('2099-12') && !d.monthHasPlannableDays('2100-01'));
}

console.log('== Textos ==');
{
    check('el día', d.dayLabel('2026-12-16') === 'miércoles 16 de diciembre', d.dayLabel('2026-12-16'));
    check('el mes', d.monthLabel('2027-01') === 'enero de 2027');
    check('una semana dentro de un mes', d.weekLabel('2026-12-16') === '13–19 de diciembre de 2026', d.weekLabel('2026-12-16'));
    check('una semana entre dos meses', d.weekLabel('2026-12-01') === '29 de noviembre – 5 de diciembre de 2026', d.weekLabel('2026-12-01'));
    check('una semana entre dos años', d.weekLabel('2026-12-30') === '27 de diciembre de 2026 – 2 de enero de 2027', d.weekLabel('2026-12-30'));
}

finish();
