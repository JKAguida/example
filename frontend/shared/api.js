export const ACCESS_TOKEN_KEY = "accessTokenJkApp";
export const PROFILE_KEY = 'profileJKApp';
/** Vigencia de esa copia: la misma que la cookie del refresh token en el servidor. */
export const PROFILE_EXPIRATION = 7 * 24 * 60 * 60 * 1000;

let refreshInProgress = null;
/** Nombre del candado entre pestañas para el refresh (ver refreshOneTabAtATime). */
const REFRESH_LOCK = 'jkapp-refresh';

export async function fetchAPI(path, data, method, retry = 0) {
    let response = await doFetch(path, data, method);
    if ((response.status === 401 && response.data.code === "ACCESS_TOKEN_EXPIRED") || (path === '/auth/me' && response.status === 401 && response.data.code === "TOKEN_INVALID")) {
        if (retry > 0) return response;

        const refreshed = await refresh();
        if (refreshed) {
            response = await fetchAPI(path, data, method, retry + 1);
        } else {
            // La sesión terminó a mitad de una petición: este es el único lugar que manda al login.
            window.location.replace("/Auth/Login/login.html");
        }
    }
    return response;
}

async function doFetch(path, data, method) {
    const token = sessionStorage.getItem(ACCESS_TOKEN_KEY);
    const config = {
        method: method,
        headers: {
            'Content-Type': 'application/json',
            'Authorization': token ? `Bearer ${token}` : ''
        },
        credentials: 'include'
    }

    if (data && method !== 'GET') {
        config.body = JSON.stringify(data);
    }
    try {
        const uri = 'http://localhost:8000' + path
        const response = await fetch(uri, config);
        console.log("[DEBUG - API]: ", response);
        const response_formated = {
            ok: response.ok,
            status: response.status,
            data: await response.json()
        }
        console.log("[DEBUG - API - FORMATED]: ", response_formated);
        return response_formated;
    } catch (error) {
        return {
            ok: false,
            status: null,
            data: null,
            error: error.message
        };
    }
}

/**
 * Pide un access token nuevo con la cookie httpOnly. Solo informa: true si lo consiguió, false si no
 * (y en ese caso limpia el token y la copia del perfil). No redirige: eso lo decide quien llama.
 * Es el único dueño de la nota `refreshInProgress`: si ya hay un refresh en curso en esta pestaña, espera
 * ese mismo. Entre pestañas los ordena refreshOneTabAtATime().
 */
async function refresh() {
    if (!refreshInProgress) {
        refreshInProgress = refreshOneTabAtATime();
    }
    try {
        const response = await refreshInProgress;
        if (response.status !== 200) {
            window.sessionStorage.removeItem(ACCESS_TOKEN_KEY);
            clearProfileCached();
            return false;
        }
        window.sessionStorage.setItem(ACCESS_TOKEN_KEY, response.data.data.accessToken);
        return true;
    } finally {
        refreshInProgress = null;
    }
}

/**
 * El refresh, de una pestaña en una. Cada refresh token sirve una sola vez, y uno ya usado cierra todas
 * las sesiones del usuario (detección de reutilización en el servidor). Dos pestañas que renuevan a la vez
 * mandan la misma cookie, y la segunda contaba como reutilización. Con un candado con nombre (Web Locks
 * API), que comparten todas las pestañas del mismo origen, la segunda espera a la primera; cuando le toca, el
 * navegador ya guardó la cookie nueva y renueva con esa.
 *
 * Sin navigator.locks (navegador antiguo, o una página servida por http fuera de localhost, que no es un
 * contexto seguro) se renueva sin candado, como antes.
 */
function refreshOneTabAtATime() {
    const request = () => doFetch("/auth/refresh", null, "POST");
    if (!globalThis.navigator?.locks) return request();
    return navigator.locks.request(REFRESH_LOCK, request);
}

/**
 * Guard de las páginas públicas (login): ¿ya hay una sesión viva en este navegador?
 * Si la hay, deja el access token nuevo en la pestaña. No redirige: la página decide.
 */
export async function hasSession() {
    return refresh();
}

/**
 * Guard de las páginas protegidas. Siempre devuelve un objeto con `state`, nunca lanza:
 *   'ok'         → hay sesión; el perfil viene en `profile`
 *   'no-session' → no hay sesión; quien lleva al login es fetchAPI
 *   'error'      → no se pudo saber (servidor caído, 500, respuesta ilegible); la sesión puede seguir viva
 */
export async function me() {
    const hasProfile = hasProfileValid();
    if (hasProfile) {
        return { state: 'ok', profile: hasProfile };
    }

    const response = await fetchAPI('/auth/me', null, 'GET');

    if (response.status === 200) return { state: 'ok', profile: saveProfile(response.data.data) };
    if (response.status === 401) return { state: 'no-session' };
    return { state: 'error' };
}

function hasProfileValid() {
    const userSaved = window.localStorage.getItem(PROFILE_KEY) || null;
    const accessTokenValid = window.sessionStorage.getItem(ACCESS_TOKEN_KEY) || false;
    if (!userSaved) return false;

    const copy = parseProfileCopy(userSaved);
    // Una fecha futura no la pudo escribir saveProfile con el reloj bien: sin este chequeo no caducaría.
    const fromFuture = copy && copy.saved_at > Date.now();
    if (!copy || fromFuture || Date.now() - copy.saved_at > PROFILE_EXPIRATION || !accessTokenValid) {
        clearProfileCached();
        return false;
    }
    return copy.profile;
}

/**
 * Lo que hay en localStorage lo pudo dejar otra versión de la app, una extensión o el propio usuario
 * desde las herramientas del navegador: se revisa su forma antes de usarlo.
 * Devuelve { saved_at, profile } si la tiene, o null si no.
 */
function parseProfileCopy(text) {
    let copy;
    try {
        copy = JSON.parse(text);
    } catch {
        return null;
    }
    if (!isObject(copy) || !Number.isFinite(copy.saved_at) || !isObject(copy.profile)) return null;
    return copy;
}

function isObject(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function saveProfile(profile) {
    const str_profile = JSON.stringify({ saved_at: Date.now(), profile });
    window.localStorage.setItem(PROFILE_KEY, str_profile);
    return profile;
}

export function clearProfileCached() {
    window.localStorage.removeItem(PROFILE_KEY);
}