// El id de una sesión de entrenamiento, generado en el navegador al pulsar "Iniciar rutina" (puede no haber red).
// Tiene que pasar la regla del servidor (UUIDv7::fromString): versión 7, variante RFC, minúsculas y con guiones.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/uuidv7.test.mjs`.
import { check, finish, importFresh } from './support/harness.mjs';

const { uuidv7 } = await importFresh('frontend/shared/uuidv7.js');

/** La misma expresión que App\Shared\Domain\ValueObject\UUIDv7. */
const CANONICAL_V7 = /^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

const T = Date.UTC(2026, 11, 14, 17, 0, 0, 123);
const zeros = bytes => bytes.fill(0);
const ones = bytes => bytes.fill(0xff);

{
    const id = uuidv7(T, zeros);
    check('con bytes aleatorios a cero sale el formato que acepta el servidor', CANONICAL_V7.test(id), id);
    check('  los 48 primeros bits son los milisegundos', parseInt(id.slice(0, 8) + id.slice(9, 13), 16) === T, id);
    check('  y lo demás es la versión, la variante y ceros', id.slice(14) === '7000-8000-000000000000', id);
}
{
    const id = uuidv7(T, ones);
    check('con bytes aleatorios a 0xff la versión y la variante no se pisan', CANONICAL_V7.test(id) && id.slice(14) === '7fff-bfff-ffffffffffff', id);
}
{
    const seen = new Set();
    let allValid = true;
    for (let i = 0; i < 200; i++) {
        const id = uuidv7();
        seen.add(id);
        allValid &&= CANONICAL_V7.test(id);
    }
    check('con el reloj y el azar del sistema: siempre válidos y 200 distintos', allValid && seen.size === 200);
}
{
    let asked = 0;
    uuidv7(T, bytes => { asked = bytes.length; return bytes; });
    check('pide 10 bytes al azar (74 bits, más los 6 de versión y variante)', asked === 10, String(asked));
}
check('uno de un milisegundo después se ordena detrás (como en la base)', uuidv7(T, ones) < uuidv7(T + 1, zeros));

finish();
