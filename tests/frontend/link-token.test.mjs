// Recorre el flujo de las dos páginas del front con un navegador de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/link-token.test.mjs`.
// Sirve para ver QUÉ petición sale (método, URL, cuerpo) y qué queda en la barra; no prueba el DOM real.
import { pathToFileURL } from 'node:url';
import path from 'node:path';

import { ROOT as root } from './support/harness.mjs';
let failures = 0;
function check(desc, ok, detail = '') {
    if (!ok) failures++;
    console.log(`${ok ? 'ok   ' : 'FALLA'} ${desc}${detail ? '  → ' + detail : ''}`);
}

class FakeElement {
    constructor(id) { this.id = id; this.value = ''; this.innerText = ''; this.children = []; this.listeners = {}; this.removed = false;
        const classes = new Set();
        this.classList = { add: c => classes.add(c), remove: c => classes.delete(c), contains: c => classes.has(c), _set: classes };
    }
    remove() { this.removed = true; }
    addEventListener(type, fn) { (this.listeners[type] ??= []).push(fn); }
    closest() { return this; }
    getElementsByClassName(cls) { return this.children.filter(c => c.classList.contains(cls)); }
    appendChild(el) { this.children.push(el); }
    removeChild(el) { this.children = this.children.filter(c => c !== el); }
    reset() { this.wasReset = true; }
    focus() { this.focused = true; }
    select() { this.selected = true; }
}

/** Monta un "navegador" nuevo con esa URL y devuelve lo que se puede observar de él. */
function browser({ pathname, search = '', hash = '', responses = [], tab = null }) {
    const elements = {};
    const body = new FakeElement('body');
    const timers = [];
    const fetches = [];
    const location = {
        pathname, search, hash,
        replaced: null, reloads: 0,
        replace(url) { this.replaced = url; },
        reload() { this.reloads++; },
    };
    const windowListeners = {};
    const documentListeners = {};
    const replaceStateCalls = [];
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    const formErrors = [];
    const win = {
        location,
        history: {
            replaceState(state, title, url) {
                replaceStateCalls.push([state, title, url]);
                const u = new URL(url, 'http://front.test');
                location.pathname = u.pathname; location.search = u.search; location.hash = u.hash;
            },
        },
        document: {
            addEventListener(type, fn) { (documentListeners[type] ??= []).push(fn); },
            getElementById(id) { return (elements[id] ??= new FakeElement(id)); },
            getElementsByTagName(tag) { return tag === 'body' ? [body] : []; },
            createElement(tag) { return new FakeElement(tag); },
        },
        addEventListener(type, fn) { (windowListeners[type] ??= []).push(fn); },
        sessionStorage: tab ?? store(), localStorage: store(),
    };
    globalThis.window = win;
    globalThis.document = win.document;
    globalThis.sessionStorage = win.sessionStorage;
    globalThis.localStorage = win.localStorage;
    globalThis.setTimeout = (fn, ms) => { timers.push({ fn, ms }); return timers.length; };
    globalThis.clearTimeout = () => {};
    globalThis.fetch = async (url, config) => {
        if (responses[0]?.network) { responses.shift(); throw new TypeError('Failed to fetch'); }
        fetches.push({ url, method: config.method, body: config.body ?? null, barAtFetch: location.pathname + location.search + location.hash });
        const r = responses.shift() ?? { status: 200, json: { msg: 'ok' } };
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    const realLog = console.log;
    return { tabStorage: win.sessionStorage, elements, timers, fetches, location, windowListeners, documentListeners, replaceStateCalls, body, formErrors, realLog };
}

async function load(relative, tag) {
    const url = pathToFileURL(path.join(root, relative)).href + '?' + tag;
    const realLog = console.log;
    console.log = () => {}; // los [DEBUG] de la app
    try { await import(url); } finally { console.log = realLog; }
}

async function fire(listeners, type, ev) {
    const realLog = console.log;
    console.log = () => {};
    try { for (const fn of listeners[type] ?? []) await fn(ev); } finally { console.log = realLog; }
    await new Promise(r => setImmediate(r));
}



const TOKEN = 'a1b2c3d4'.repeat(8);
const C_PAGE = '/Auth/ConfirmAccount/confirm-account.html';
const R_PAGE = '/Auth/ResetPassword/reset-password.html';
const OTHER = 'ffee0011'.repeat(8);
let n = 0;
async function open(page, jsfile, hash, responses = [], tab = null) {
    const b = browser({ pathname: page, hash, responses, tab });
    await load(jsfile, 'p' + (++n));
    await fire(b.documentListeners, 'DOMContentLoaded');
    b.elements['form'].getElementsByClassName = cls => ['rawPassword', 'rawPasswordRepeat'].map(id => b.elements[id]).filter(e => e && e.classList.contains(cls));
    return b;
}
const stored = (b) => b.tabStorage.getItem('jkapp.linkToken.' + C_PAGE) ?? b.tabStorage.getItem('jkapp.linkToken.' + R_PAGE);

const C_JS = 'frontend/Auth/ConfirmAccount/confirm-account.js';
const confirmOpen = (hash, responses, tab) => open(C_PAGE, C_JS, hash, responses, tab);
async function confirmSubmit(b, password) {
    b.elements['rawPassword'].value = password;
    await fire(b.elements['form'].listeners, 'submit', { preventDefault() {} });
}

console.log('== confirm-account.js: el token sobrevive a una recarga ==');
{
    const first = await confirmOpen('#confirmation=' + TOKEN);
    check('al abrir el enlace, el token queda guardado en esta pestaña y la barra limpia', stored(first) === TOKEN && first.location.hash === '', String(stored(first)));
    const reloaded = await confirmOpen('', [{ status: 200, json: { msg: 'Cuenta confirmada' } }], first.tabStorage);
    check('  al recargar (sin "#") el formulario sigue ahí', !reloaded.elements['form'].classList.contains('hidden') && reloaded.elements['confirm-msg'].innerText !== 'No se encontró el token de confirmación.');
    await confirmSubmit(reloaded, 'mi contraseña');
    check('  y confirma con el token guardado', reloaded.fetches[0]?.body === JSON.stringify({ confirmation: TOKEN, rawPassword: 'mi contraseña' }));
    check('  confirmada la cuenta, el token se borra', stored(reloaded) === null);
}
{
    const b = await confirmOpen('#confirmation=' + TOKEN, [{ status: 401, json: { code: 'BAD_CREDENTIALS', msg: 'x' } }]);
    await confirmSubmit(b, 'otra');
    check('contraseña equivocada: el token se queda (el enlace sigue sirviendo)', stored(b) === TOKEN);
}
{
    const b = await confirmOpen('#confirmation=' + TOKEN, [{ network: true }]);
    await confirmSubmit(b, 'mi contraseña');
    check('servidor caído: el token se queda', stored(b) === TOKEN);
}
for (const code of ['TOKEN_INVALID', 'TOKEN_EXPIRED']) {
    const b = await confirmOpen('#confirmation=' + TOKEN, [{ status: 401, json: { code, msg: 'x' } }]);
    await confirmSubmit(b, 'mi contraseña');
    check(`enlace que no vale (${code}): el token se borra`, stored(b) === null);
}
{
    const first = await confirmOpen('#confirmation=' + TOKEN);
    const second = await confirmOpen('#confirmation=' + OTHER, [{ status: 200, json: { msg: 'ok' } }], first.tabStorage);
    await confirmSubmit(second, 'mi contraseña');
    check('un enlace nuevo sustituye al guardado', second.fetches[0]?.body?.includes(OTHER) === true);
}
{
    const b = await confirmOpen('');
    check('sin "#" y sin nada guardado: avisa como antes', b.elements['confirm-msg'].innerText === 'No se encontró el token de confirmación.');
}

const R_JS = 'frontend/Auth/ResetPassword/reset-password.js';
const resetOpen = (hash, responses, tab) => open(R_PAGE, R_JS, hash, responses, tab);
async function resetSubmit(b, password) {
    b.elements['rawPassword'].value = password;
    b.elements['rawPasswordRepeat'].value = password;
    await fire(b.elements['reset-pwd-btn'].listeners, 'click', { preventDefault() {} });
}
console.log('== reset-password.js: el token sobrevive a una recarga ==');
{
    const first = await resetOpen('#confirmation=' + TOKEN, [{ status: 200, json: { msg: 'Token válido' } }]);
    check('al abrir el enlace: verifica, guarda el token y limpia la barra', first.fetches.length === 1 && stored(first) === TOKEN && first.location.hash === '');
    const reloaded = await resetOpen('', [{ status: 200, json: { msg: 'Token válido' } }, { status: 200, json: { msg: 'Contraseña cambiada' } }], first.tabStorage);
    check('  al recargar vuelve a verificar con el token guardado, sin mandar a pedir otro correo', reloaded.fetches[0]?.body === JSON.stringify({ confirmation: TOKEN }) && reloaded.location.replaced === null, String(reloaded.location.replaced));
    await resetSubmit(reloaded, 'contraseña nueva');
    check('  cambia la contraseña con ese token', reloaded.fetches[1]?.body === JSON.stringify({ confirmation: TOKEN, rawPassword: 'contraseña nueva' }), reloaded.fetches[1]?.body);
    check('  y después lo borra', stored(reloaded) === null);
}
{
    const b = await resetOpen('#confirmation=' + TOKEN, [{ status: 401, json: { code: 'TOKEN_EXPIRED', msg: 'x' } }]);
    check('enlace caducado al verificar: el token se borra', stored(b) === null);
}
{
    const b = await resetOpen('#confirmation=' + TOKEN, [{ status: 200, json: { msg: 'ok' } }, { status: 401, json: { code: 'TOKEN_INVALID', msg: 'x' } }]);
    await resetSubmit(b, 'contraseña nueva');
    check('enlace que deja de valer al cambiarla: el token se borra', stored(b) === null);
}
{
    const b = await resetOpen('#confirmation=' + TOKEN, [{ network: true }]);
    check('servidor caído al verificar: el token se queda', stored(b) === TOKEN);
}
console.log(failures === 0 ? 'TODO BIEN (navegador de mentira)' : `${failures} FALLAS`);
process.exit(failures === 0 ? 0 : 1);
