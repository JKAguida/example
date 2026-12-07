import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";

/** Cómo se le muestra al usuario cada rol que manda el backend (los valores de `RoleType`). */
const ROLE_LABELS = new Map([
    ['user_role', 'Usuario'],
    ['admin_role', 'Administrador'],
]);

init();

async function init() {
    const session = await me();

    if (session.state === 'ok') {
        renderProfile(session.profile);
    }

    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo cargar tu perfil. Intenta de nuevo más tarde.');
    }
}

function renderProfile(profile) {
    const main = window.document.querySelector('.layout__main');
    const section = window.document.createElement('section');
    const title = window.document.createElement('h1');
    const list = window.document.createElement('dl');

    section.classList.add('profile');
    title.classList.add('heading');
    title.textContent = 'Mi perfil';
    list.classList.add('profile__data');

    list.append(
        profileRow('Nombre', profile.userName),
        profileRow('Apellidos', profile.lastName),
        profileRow('Email', profile.email),
        profileRow('Roles', rolesText(profile.roles)),
    );

    section.append(title, list);
    main.replaceChildren(section);
}

// El perfil puede venir de la copia guardada, que solo se valida por estructura: un campo puede faltar
// o no ser texto. En ese caso se pinta un guion en lugar de "undefined".
function profileRow(label, value) {
    const row = window.document.createElement('div');
    const term = window.document.createElement('dt');
    const detail = window.document.createElement('dd');

    row.classList.add('profile__row');
    term.classList.add('profile__label');
    detail.classList.add('profile__value');
    term.textContent = label;
    detail.textContent = typeof value === 'string' && value.trim() !== '' ? value : '—';

    row.append(term, detail);
    return row;
}

// Un rol que no esté en ROLE_LABELS se muestra tal cual llega, para que no desaparezca de la pantalla.
function rolesText(roles) {
    if (!Array.isArray(roles)) return '';
    return roles
        .filter(role => typeof role === 'string')
        .map(role => ROLE_LABELS.get(role) ?? role)
        .join(', ');
}
