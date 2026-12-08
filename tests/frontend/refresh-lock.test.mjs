// Dos pestañas que renuevan a la vez, con un navegador de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/refresh-lock.test.mjs`.
// El servidor de mentira rota como el real: cada refresh con la cookie vigente da otra cookie; una cookie ya
// usada da 401 y cierra todas las sesiones (sin cookie vigente). El "navegador" guarda la cookie nueva al
// recibir la respuesta, antes de que la página lea el cuerpo, como hace uno de verdad.
import { pathToFileURL } from 'node:url';
import path from 'node:path';

import { ROOT as root } from './support/harness.mjs';
let failures = 0;
function check(desc, ok, detail = '') {
    if (!ok) failures++;
    console.log(`${ok ? 'ok   ' : 'FALLA'} ${desc}${detail ? '  → ' + detail : ''}`);
}

function setup({ withLocks }) {
    const jar = { cookie: 'c0', used: new Set(), next: 1 };
    const log = [];
    const lockLog = [];
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    globalThis.window = { sessionStorage: store(), localStorage: store(), location: { replace(url) { log.push('replace ' + url); } } };
    globalThis.sessionStorage = window.sessionStorage;
    globalThis.localStorage = window.localStorage;
    // Candado de mentira con nombre, en orden de llegada, compartido por las "pestañas".
    const queues = new Map();
    const locks = {
        request(name, callback) {
            lockLog.push(name);
            const previous = queues.get(name) ?? Promise.resolve();
            const run = previous.then(() => callback({ name }));
            queues.set(name, run.catch(() => {}));
            return run;
        },
    };
    Object.defineProperty(globalThis, 'navigator', { value: withLocks ? { locks } : {}, configurable: true, writable: true });
    let inFlight = 0, maxInFlight = 0;
    globalThis.fetch = async (url, config) => {
        const sent = jar.cookie;
        inFlight++; maxInFlight = Math.max(maxInFlight, inFlight);
        await new Promise(r => setTimeout(r, 20));   // la red
        inFlight--;
        if (url.endsWith('/auth/refresh')) {
            if (sent === null || jar.used.has(sent)) {
                jar.cookie = null;                   // reutilización: se cierran todas
                log.push(`refresh con ${sent}: 401`);
                return { ok: false, status: 401, json: async () => ({ code: 'TOKEN_INVALID', msg: 'x' }) };
            }
            jar.used.add(sent);
            jar.cookie = 'c' + jar.next++;
            log.push(`refresh con ${sent}: 200`);
            return { ok: true, status: 200, json: async () => ({ data: { accessToken: 'at-' + jar.cookie } }) };
        }
        return { ok: true, status: 200, json: async () => ({}) };
    };
    return { jar, log, lockLog, maxInFlight: () => maxInFlight };
}

let n = 0;
async function tab() {
    const realLog = console.log; console.log = () => {};
    try { return await import(pathToFileURL(path.join(root, 'frontend/shared/api.js')).href + '?t' + (++n)); } finally { console.log = realLog; }
}
async function quiet(fn) { const realLog = console.log; console.log = () => {}; try { return await fn(); } finally { console.log = realLog; } }

console.log('== dos pestañas renuevan a la vez (restaurar el navegador con dos pestañas de la app) ==');
{
    const env = setup({ withLocks: true });
    const a = await tab(), b = await tab();
    const [ra, rb] = await quiet(() => Promise.all([a.hasSession(), b.hasSession()]));
    check('las dos siguen con sesión', ra === true && rb === true, `${ra} / ${rb}`);
    check('  las peticiones salen de una en una, no a la vez', env.maxInFlight() === 1, String(env.maxInFlight()));
    check('  la segunda renueva con la cookie que dejó la primera, no con la vieja', JSON.stringify(env.log) === JSON.stringify(['refresh con c0: 200', 'refresh con c1: 200']), env.log.join(' | '));
    check('  queda una sesión vigente (no se cerró todo)', env.jar.cookie === 'c2', String(env.jar.cookie));
    check('  usa un candado con nombre, el mismo en las dos', env.lockLog.length === 2 && new Set(env.lockLog).size === 1, env.lockLog.join(','));
}
{
    const env = setup({ withLocks: true });
    const a = await tab();
    const results = await quiet(() => Promise.all([a.hasSession(), a.hasSession(), a.hasSession()]));
    check('en una misma pestaña, tres llamadas a la vez comparten un solo refresh', results.every(r => r === true) && env.log.length === 1, env.log.join(' | '));
}
{
    const env = setup({ withLocks: true });
    env.jar.used.add('c0');
    const a = await tab();
    const r = await quiet(() => a.hasSession());
    check('con una cookie ya usada sigue informando que no hay sesión', r === false && a !== null);
}
{
    const env = setup({ withLocks: false });
    const a = await tab();
    const r = await quiet(() => a.hasSession());
    check('un navegador sin navigator.locks renueva igual, sin candado', r === true && env.log.length === 1, env.log.join(' | '));
}
console.log(failures === 0 ? 'TODO BIEN (navegador de mentira)' : `${failures} FALLAS`);
process.exit(failures === 0 ? 0 : 1);
