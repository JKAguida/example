// El guard de frontend/shared/api.js (fetchAPI, me, hasSession) ante lo que puede responder el refresh.
// Con un navegador y un servidor de mentira: prueba qué peticiones salen, qué se guarda y adónde se manda,
// no un navegador real.
import { check, finish, importFresh, quiet } from './support/harness.mjs';

const LOGIN = '/Auth/Login/login.html';
const expired = { status: 401, json: { code: 'ACCESS_TOKEN_EXPIRED', msg: 'x' } };
const invalid = { status: 401, json: { code: 'TOKEN_INVALID', msg: 'x' } };
const refreshed = { status: 200, json: { data: { accessToken: 'token-nuevo' } } };
const profile = { status: 200, json: { data: { userName: 'Ana' } } };
const serverError = { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } };
const down = { network: true };

/**
 * Prepara un navegador con un access token caducado en la pestaña y una copia del perfil, y un servidor que
 * responde, por ruta y en orden, lo de `routes`. Devuelve el módulo api.js recién cargado.
 */
async function open(routes, { token = 'token-viejo', profileCopy = true } = {}) {
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    const env = { calls: [], replaced: null };
    globalThis.window = {
        sessionStorage: store(), localStorage: store(),
        location: { replace(url) { env.replaced = url; } },
    };
    globalThis.sessionStorage = window.sessionStorage;
    globalThis.localStorage = window.localStorage;
    Object.defineProperty(globalThis, 'navigator', { value: {}, configurable: true, writable: true });
    if (token) window.sessionStorage.setItem('accessTokenJkApp', token);
    // Una copia caducada: obliga a me() a preguntar al servidor, y deja ver si se borra.
    if (profileCopy) window.localStorage.setItem('profileJKApp', JSON.stringify({ saved_at: 1, profile: { userName: 'Ana' } }));
    globalThis.fetch = async (url, config) => {
        const route = url.replace('http://localhost:8000', '');
        env.calls.push(`${config.method} ${route}`);
        const r = routes[route]?.shift();
        if (!r) throw new Error(`sin respuesta preparada para ${route}`);
        if (r.network) throw new Error('Failed to fetch');
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    env.api = await importFresh('frontend/shared/api.js');
    env.token = () => window.sessionStorage.getItem('accessTokenJkApp');
    return env;
}

console.log('== me(): el refresh responde algo que no es 200 ni 401 ==');
{
    const env = await open({ '/auth/me': [expired], '/auth/refresh': [serverError] });
    const s = await quiet(() => env.api.me());
    check("refresh con 500: me() da 'error', no 'no-session'", s.state === 'error', JSON.stringify(s));
    check('  no manda al login', env.replaced === null, String(env.replaced));
    check('  no borra el access token de la pestaña', env.token() === 'token-viejo', String(env.token()));
}
{
    const env = await open({ '/auth/me': [expired], '/auth/refresh': [down] });
    const s = await quiet(() => env.api.me());
    check("servidor caído durante el refresh: me() da 'error'", s.state === 'error', JSON.stringify(s));
    check('  ni login ni token borrado', env.replaced === null && env.token() === 'token-viejo');
}

console.log('== me(): sin sesión de verdad ==');
{
    const env = await open({ '/auth/me': [expired], '/auth/refresh': [invalid] });
    const s = await quiet(() => env.api.me());
    check("refresh con 401: me() da 'no-session' y manda al login", s.state === 'no-session' && env.replaced === LOGIN, `${JSON.stringify(s)} ${env.replaced}`);
    check('  borra el token y la copia del perfil', env.token() === null && window.localStorage.getItem('profileJKApp') === null);
}
{
    const env = await open({ '/auth/me': [invalid, invalid], '/auth/refresh': [refreshed] });
    const s = await quiet(() => env.api.me());
    check("/auth/me sigue en 401 tras un refresh bueno: manda al login", env.replaced === LOGIN, String(env.replaced));
    check("  me() da 'no-session'", s.state === 'no-session', JSON.stringify(s));
    check('  borra el token nuevo y la copia del perfil', env.token() === null && window.localStorage.getItem('profileJKApp') === null, String(env.token()));
    check('  no vuelve a renovar en bucle (un solo refresh)', env.calls.filter(c => c.endsWith('/auth/refresh')).length === 1, env.calls.join(' | '));
}

console.log('== me(): el camino bueno sigue igual ==');
{
    const env = await open({ '/auth/me': [expired, profile], '/auth/refresh': [refreshed] });
    const s = await quiet(() => env.api.me());
    check("token caducado → refresh 200 → me() da 'ok' con el perfil", s.state === 'ok' && s.profile.userName === 'Ana', JSON.stringify(s));
    check('  guarda el token nuevo y no redirige', env.token() === 'token-nuevo' && env.replaced === null);
}

console.log('== fetchAPI en otra ruta ==');
{
    const env = await open({ '/training/exercises': [expired], '/auth/refresh': [serverError] });
    const r = await quiet(() => env.api.fetchAPI('/training/exercises', null, 'GET'));
    check('refresh con 500: devuelve una respuesta fallida que no es 401 (la página avisa)', r.ok === false && r.status !== 401 && r.status !== 200, JSON.stringify(r));
    check('  sin login y con el token intacto', env.replaced === null && env.token() === 'token-viejo');
}
{
    const env = await open({ '/training/exercises': [invalid] });
    const r = await quiet(() => env.api.fetchAPI('/training/exercises', null, 'GET'));
    check('TOKEN_INVALID fuera de /auth/me no renueva ni redirige (lo usan los enlaces de los correos)', r.status === 401 && env.calls.length === 1 && env.replaced === null, env.calls.join(' | '));
}

console.log('== hasSession() (guard del login) ==');
{
    const env = await open({ '/auth/refresh': [serverError] }, { token: null });
    const r = await quiet(() => env.api.hasSession());
    check('refresh con 500: false, sin redirigir y sin borrar la copia del perfil', r === false && env.replaced === null && window.localStorage.getItem('profileJKApp') !== null);
}
{
    const env = await open({ '/auth/refresh': [refreshed] }, { token: null });
    const r = await quiet(() => env.api.hasSession());
    check('refresh 200: true y deja el token en la pestaña', r === true && env.token() === 'token-nuevo');
}
{
    const env = await open({ '/auth/refresh': [invalid] }, { token: null });
    const r = await quiet(() => env.api.hasSession());
    check('refresh 401: false, borra la copia del perfil y no redirige (la página decide)', r === false && env.replaced === null && window.localStorage.getItem('profileJKApp') === null);
}

finish();
