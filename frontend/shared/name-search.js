// El buscador por nombre de las listas ("Mis ejercicios", "Mis rutinas", "Mis plantillas"). Solo calcula: qué se
// muestra y qué dicen el contador y el aviso. Pintarlo, y abrir o cerrar el formulario, lo hace cada página.

/** "Curl de BÍCEPS" → "curl de biceps": quita los acentos (NFD separa la letra de su tilde) y pasa a minúsculas. */
export function comparable(text) {
    return String(text).normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('es');
}

/**
 * Los elementos cuyo nombre contiene lo escrito, sin distinguir mayúsculas ni acentos ni espacios a los lados, en el
 * orden en que llegaron.
 *
 * @param {Array<{name?: unknown}>} items
 * @param {string} query lo escrito en el buscador
 * @param {{one: string, many: string, none: string}} words p. ej. { one: 'rutina', many: 'rutinas', none: 'Ninguna rutina' }
 * @returns {{shown: Array, count: string, noMatch: string}} lo que se pinta, el contador ("8 rutinas" sin buscar,
 *   "3 de 8" buscando) y el aviso para cuando no coincide nada (con lo escrito, para pintarlo como texto)
 */
export function searchByName(items, query, { one, many, none }) {
    const typed = String(query).trim();
    const wanted = comparable(typed);
    const shown = wanted === '' ? items : items.filter(item => comparable(item?.name ?? '').includes(wanted));
    const count = wanted === ''
        ? `${items.length} ${items.length === 1 ? one : many}`
        : `${shown.length} de ${items.length}`;
    return { shown, count, noMatch: `${none} coincide con «${typed}».` };
}
