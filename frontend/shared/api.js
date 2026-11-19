export const ACCESS_TOKEN_KEY = "accessTokenJkApp";
export const PROFILE_KEY = 'profileJKApp';
/** Vigencia de esa copia: la misma que la cookie del refresh token en el servidor. */
export const PROFILE_EXPIRATION = 7 * 24 * 60 * 60 * 1000;

let refreshInProgress = null;

export async function fetchAPI(path, data, method, retry = 0) {
    let response = await doFetch(path, data, method);
    if ((response.status === 401 && response.data.code === "ACCESS_TOKEN_EXPIRED") || (path === '/auth/me' && response.status === 401 && response.data.code === "TOKEN_INVALID")) {
        if (retry > 0) return response;
        // Guarda la peticion de refresh
        let refreshed = null;
        if (!refreshInProgress) {
            refreshInProgress = doFetch("/auth/refresh", null, "POST");
        }
        refreshed = await refresh(refreshInProgress);

        if (refreshed) {
            response = await fetchAPI(path, data, method, retry + 1);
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

async function refresh(refreshPromise) {
    try {
        const response = await refreshPromise;
        if (response.status !== 200) {
            window.sessionStorage.removeItem(ACCESS_TOKEN_KEY);
            clearProfileCached();
            window.location.replace("/Auth/Login/login.html");
            return false;
        }
        window.sessionStorage.setItem(ACCESS_TOKEN_KEY, response.data.data.accessToken);
        return true;
    } finally {
        refreshInProgress = null;
    }
}

export async function me() {
    const hasProfile = hasProfileValid();
    if (hasProfile) {
        return hasProfile;
    }

    const response = await fetchAPI('/auth/me', null, 'GET');

    if (response.status === 200) return saveProfile(response.data.data);
}

function hasProfileValid() {
    const userSaved = window.localStorage.getItem(PROFILE_KEY) || null;
    const accessTokenValid = window.sessionStorage.getItem(ACCESS_TOKEN_KEY) || false;
    if (!userSaved) return false;

    const { saved_at, profile } = JSON.parse(userSaved);
    if (!profile || Date.now() - saved_at > PROFILE_EXPIRATION || !accessTokenValid) {
        clearProfileCached();
        return false;
    }
    return profile;
}

function saveProfile(profile) {
    const str_profile = JSON.stringify({ saved_at: Date.now(), profile });
    window.localStorage.setItem(PROFILE_KEY, str_profile);
    return profile;
}

export function clearProfileCached() {
    window.localStorage.removeItem(PROFILE_KEY);
}