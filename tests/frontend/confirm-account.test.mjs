// Recorre el flujo de las dos páginas del front con un navegador de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/confirm-account.test.mjs`.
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
function browser({ pathname, search = '', hash = '', responses = [] }) {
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
        sessionStorage: store(), localStorage: store(),
    };
    globalThis.window = win;
    globalThis.document = win.document;
    globalThis.sessionStorage = win.sessionStorage;
    globalThis.localStorage = win.localStorage;
    globalThis.setTimeout = (fn, ms) => { timers.push({ fn, ms }); return timers.length; };
    globalThis.clearTimeout = () => {};
    globalThis.fetch = async (url, config) => {
        fetches.push({ url, method: config.method, body: config.body ?? null, barAtFetch: location.pathname + location.search + location.hash });
        const r = responses.shift() ?? { status: 200, json: { msg: 'ok' } };
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    const realLog = console.log;
    return { elements, timers, fetches, location, windowListeners, documentListeners, replaceStateCalls, body, formErrors, realLog };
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
const PAGE = '/Auth/ConfirmAccount/confirm-account.html';
const JSFILE = 'frontend/Auth/ConfirmAccount/confirm-account.js';
let n = 0;
async function open(hash, responses = []) {
    const b = browser({ pathname: PAGE, hash, responses });
    await load(JSFILE, 'c' + (++n));
    await fire(b.documentListeners, 'DOMContentLoaded');
    // El formulario "contiene" el campo de la contraseña: así se ven sus errores.
    b.elements['form'].getElementsByClassName = cls => [b.elements['rawPassword']].filter(e => e.classList.contains(cls));
    return b;
}
async function submit(b, password) {
    b.elements['rawPassword'].value = password;
    await fire(b.elements['form'].listeners, 'submit', { preventDefault() {} });
}

console.log('== confirm-account.js (pide la contraseña) ==');
{
    const b = await open('#confirmation=' + TOKEN, [{ status: 200, json: { msg: 'Cuenta confirmada, ya puede iniciar sesión' } }]);
    check('al abrir el enlace no sale ninguna petición: primero se pide la contraseña', b.fetches.length === 0, String(b.fetches.length));
    check('  el formulario se muestra y el campo recibe el foco', !b.elements['form'].classList.contains('hidden') && b.elements['rawPassword'].focused === true);
    check('  la barra queda sin el token', JSON.stringify(b.replaceStateCalls) === JSON.stringify([[null, '', PAGE]]) && b.location.hash === '');
    await submit(b, ' mi contraseña ');
    check('al enviar: una petición POST /auth/confirm sin nada en la URL', b.fetches.length === 1 && b.fetches[0].method === 'POST' && b.fetches[0].url === 'http://localhost:8000/auth/confirm', `${b.fetches[0]?.method} ${b.fetches[0]?.url}`);
    check('  con el token y la contraseña tal cual en el cuerpo', b.fetches[0]?.body === JSON.stringify({ confirmation: TOKEN, rawPassword: ' mi contraseña ' }), b.fetches[0]?.body?.replace(TOKEN, '<token>'));
    check('  pinta el mensaje del servidor', b.elements['confirm-msg'].innerText === 'Cuenta confirmada, ya puede iniciar sesión' && !b.elements['confirm-container'].classList.contains('hidden'));
    b.timers.forEach(t => t.fn());
    check('  y manda al login', b.location.replaced === '/Auth/Login/login.html', String(b.location.replaced));
}
{
    const b = await open('#confirmation=' + TOKEN);
    await submit(b, '   ');
    check('contraseña vacía: no sale ninguna petición y el campo queda marcado', b.fetches.length === 0 && b.elements['rawPassword'].classList.contains('error'), String(b.fetches.length));
}
{
    const b = await open('#confirmation=' + TOKEN, [
        { status: 401, json: { code: 'BAD_CREDENTIALS', msg: 'Las credenciales de autenticación son incorrectas.' } },
        { status: 200, json: { msg: 'Cuenta confirmada, ya puede iniciar sesión' } },
    ]);
    await submit(b, 'otra contraseña');
    check('contraseña equivocada (BAD_CREDENTIALS): avisa con el mensaje del servidor', b.body.children.some(c => c.classList.contains('toast--error')));
    b.timers.forEach(t => t.fn());
    check('  no redirige a ningún sitio', b.location.replaced === null, String(b.location.replaced));
    check('  el formulario vuelve a mostrarse con el campo seleccionado', !b.elements['form'].classList.contains('hidden') && b.elements['rawPassword'].selected === true);
    await submit(b, 'la buena');
    check('  y se puede volver a intentar con el mismo enlace', b.fetches.length === 2 && b.fetches[1].body === JSON.stringify({ confirmation: TOKEN, rawPassword: 'la buena' }));
}
for (const code of ['TOKEN_INVALID', 'TOKEN_EXPIRED']) {
    const b = await open('#confirmation=' + TOKEN, [{ status: 401, json: { code, msg: 'El token no es válido.' } }]);
    await submit(b, 'mi contraseña');
    b.timers.forEach(t => t.fn());
    check(`enlace que no vale (${code}): una sola petición, sin refresh, y va a pedir otro correo`, b.fetches.length === 1 && b.location.replaced === '/Auth/ResendConfirmAccountToken/resendConfirmAccountToken.html', `${b.fetches.length} / ${b.location.replaced}`);
}
{
    const b = await open('');
    check('sin token: avisa, y el formulario no se arma ni se enseña', b.elements['confirm-msg'].innerText === 'No se encontró el token de confirmación.' && (b.elements['form'].listeners.submit ?? []).length === 0 && b.elements['rawPassword'].focused !== true, b.elements['confirm-msg'].innerText);
}
{
    const b = await open('#confirmation=' + TOKEN);
    await fire(b.windowListeners, 'hashchange');
    check('otro enlace pegado en la misma pestaña (hashchange): recarga la página', b.location.reloads === 1);
}
console.log(failures === 0 ? 'TODO BIEN (navegador de mentira)' : `${failures} FALLAS`);
process.exit(failures === 0 ? 0 : 1);
