// El aviso de "demasiados intentos" (429): la función que arma el texto y las cuatro páginas que la usan, con un
// navegador de mentira y un servidor falso. No prueba el DOM real ni el CSS.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/too-many-attempts.test.mjs`.
import { check, finish, importFresh, quiet } from './support/harness.mjs';

const SERVER_MSG = 'Demasiados intentos. Vuelve a intentarlo más tarde.';
const wait = minutes => `Demasiados intentos. Vuelve a intentarlo en ${minutes}.`;
/** El sobre tal como lo manda la API. */
const tooMany = data => ({ status: 'error', code: 'TOO_MANY_ATTEMPTS', msg: SERVER_MSG, data, metadata: null });

console.log('== error-message.js ==');
const { errorMessage } = await importFresh('frontend/shared/error-message.js');

// Hacia arriba: con el redondeo normal, quien vuelve a la hora indicada sigue bloqueado.
for (const [seconds, minutes] of [
    [1, '1 minuto'], [59, '1 minuto'], [60, '1 minuto'], [61, '2 minutos'],
    [754, '13 minutos'], [900, '15 minutos'], [3600, '60 minutos'],
]) {
    const text = errorMessage(tooMany({ retryAfterSeconds: seconds }));
    check(`${seconds} segundos: ${minutes}`, text === wait(minutes), text);
}

const { data: _, ...withoutData } = tooMany(null);
for (const [desc, body] of [
    ['0 segundos', tooMany({ retryAfterSeconds: 0 })],
    ['segundos negativos', tooMany({ retryAfterSeconds: -5 })],
    ['segundos como texto', tooMany({ retryAfterSeconds: '754' })],
    ['segundos null', tooMany({ retryAfterSeconds: null })],
    ['segundos infinitos', tooMany({ retryAfterSeconds: Infinity })],
    ['data sin los segundos', tooMany({})],
    ['data null', tooMany(null)],
    ['cuerpo sin data', withoutData],
]) {
    const text = errorMessage(body);
    check(`${desc}: el mensaje del servidor`, text === SERVER_MSG, text);
}
{
    const text = errorMessage({ ...tooMany({ retryAfterSeconds: 754 }), code: 'OTRO_CODIGO', msg: 'Otro error.' });
    check('con otro code, el mensaje del servidor aunque traiga los segundos', text === 'Otro error.', text);
}

class FakeElement {
    constructor(id) {
        this.id = id; this.value = ''; this.innerText = ''; this.children = []; this.listeners = {};
        const classes = new Set();
        this.classList = { add: c => classes.add(c), remove: c => classes.delete(c), contains: c => classes.has(c) };
    }
    remove() {}
    addEventListener(type, fn) { (this.listeners[type] ??= []).push(fn); }
    closest() { return this; }
    getElementsByClassName(cls) { return this.children.filter(c => c.classList.contains(cls)); }
    appendChild(el) { this.children.push(el); }
}

/** Abre una página con su formulario ya relleno. El servidor contesta `answer` a todo menos al refresh. */
async function open(page, answer) {
    const elements = {};
    const documentListeners = {};
    const body = new FakeElement('body');
    const b = { elements, body, fetches: [], timers: [], replaced: null };
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    globalThis.window = {
        location: { replace(url) { b.replaced = url; } },
        document: {
            addEventListener(type, fn) { (documentListeners[type] ??= []).push(fn); },
            getElementById(id) { return (elements[id] ??= new FakeElement(id)); },
            getElementsByTagName: tag => tag === 'body' ? [body] : [],
            createElement: tag => new FakeElement(tag),
        },
        sessionStorage: store(), localStorage: store(),
    };
    globalThis.document = window.document;
    globalThis.sessionStorage = window.sessionStorage;
    globalThis.localStorage = window.localStorage;
    globalThis.setTimeout = (fn, ms) => { b.timers.push(ms); return b.timers.length; };
    globalThis.clearTimeout = () => {};
    globalThis.fetch = async (url, config) => {
        const path = url.replace('http://localhost:8000', '');
        b.fetches.push(`${config.method} ${path}`);
        // El login pregunta al abrirse si ya hay una sesión: aquí nunca la hay.
        const r = path === '/auth/refresh' ? { status: 401, json: { code: 'TOKEN_INVALID', msg: 'Sin sesión.' } } : answer;
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };

    await importFresh(page.file);
    await quiet(async () => {
        for (const fn of documentListeners.DOMContentLoaded) await fn();
        await new Promise(r => setImmediate(r));
    });
    // Los campos cuelgan del formulario: así se ven sus errores, y reset() los vacía como el de verdad.
    const fields = Object.keys(page.fields).map(id => window.document.getElementById(id));
    elements.form.getElementsByClassName = cls => fields.filter(f => f.classList.contains(cls));
    elements.form.reset = () => fields.forEach(f => { f.value = ''; });
    for (const [id, value] of Object.entries(page.fields)) elements[id].value = value;
    // Solo interesa lo que pase desde el clic.
    b.fetches.length = 0;
    return b;
}

async function submit(b, page) {
    await quiet(async () => {
        for (const fn of b.elements[page.button].listeners.click) await fn({ preventDefault() {} });
        await new Promise(r => setImmediate(r));
    });
}

const PAGES = [
    {
        name: 'login', file: 'frontend/Auth/Login/login.js', button: 'login-btn', request: 'POST /auth/login',
        fields: { email: 'ana@example.com', rawPassword: 'una contraseña' }, toast: 'toast--error', ms: 3000,
    },
    {
        name: 'registro', file: 'frontend/Auth/Register/register.js', button: 'register-btn', request: 'POST /auth/register',
        fields: { userName: 'Ana', lastName: 'Pérez', email: 'ana@example.com', rawPassword: 'una contraseña', rawPasswordRepeat: 'una contraseña' },
        toast: 'toast--warning', ms: 5000,
    },
    {
        name: 'recuperar contraseña', file: 'frontend/Auth/RecoverAccount/recover.js', button: 'recover-btn',
        request: 'POST /auth/request-new-password', fields: { email: 'ana@example.com' }, toast: 'toast--error', ms: 3000,
    },
    {
        name: 'reenviar confirmación', file: 'frontend/Auth/ResendConfirmAccountToken/resendConfirmAccountToken.js', button: 'recover-btn',
        request: 'POST /auth/resend-confirm-account', fields: { email: 'ana@example.com' }, toast: 'toast--error', ms: 3000,
    },
];

const CASES = [
    ['429 con los segundos', { status: 429, json: tooMany({ retryAfterSeconds: 754 }) }, wait('13 minutos')],
    ['429 sin los segundos', { status: 429, json: tooMany(null) }, SERVER_MSG],
    // Manda el code, no el status.
    ['429 con otro code', { status: 429, json: { code: 'OTRO_CODIGO', msg: 'Otro límite.', data: { retryAfterSeconds: 754 } } }, 'Otro límite.'],
    ['otro error (401 BAD_CREDENTIALS)', { status: 401, json: { status: 'error', code: 'BAD_CREDENTIALS', msg: 'Las credenciales de autenticación son incorrectas.', data: null, metadata: null } }, 'Las credenciales de autenticación son incorrectas.'],
];

for (const page of PAGES) {
    console.log(`== ${page.name} ==`);
    for (const [desc, answer, expected] of CASES) {
        const b = await open(page, answer);
        await submit(b, page);
        const toasts = b.body.children;
        const text = toasts[0]?.children[0]?.innerText;
        check(`${desc}: avisa una vez con "${expected}"`, toasts.length === 1 && text === expected, `${toasts.length}: ${text}`);
        check('  con el tipo y la duración de toast de siempre', toasts[0]?.classList.contains(page.toast) && JSON.stringify(b.timers) === JSON.stringify([page.ms]), JSON.stringify(b.timers));
        check('  una sola petición: ni refresh ni reintento', JSON.stringify(b.fetches) === JSON.stringify([page.request]), b.fetches.join(', '));
        check('  no se va a otra página', b.replaced === null, String(b.replaced));
        check('  lo escrito sigue en los campos', Object.entries(page.fields).every(([id, value]) => b.elements[id].value === value));
        check('  vuelve el formulario y se oculta el spinner', !b.elements.form.classList.contains('hidden') && b.elements.spinner.classList.contains('hidden'));
    }
}

finish();
