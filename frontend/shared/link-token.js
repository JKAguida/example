/**
 * El token de los enlaces de los correos (confirmar la cuenta, cambiar la contraseña).
 *
 * El enlace lo trae tras "#" (...#confirmation=<token>): el navegador no manda esa parte al servidor, así
 * que no queda en ningún registro de accesos. takeLinkToken() lo lee y lo quita de la barra enseguida, para
 * que no se quede a la vista ni viaje con la URL si alguien la copia.
 *
 * Se guarda en sessionStorage hasta que se gasta o resulta que no vale (forgetLinkToken()). Así una recarga
 * no lo pierde: en el móvil, salir al gestor de contraseñas puede recargar la página. sessionStorage es de
 * esta pestaña y se borra al cerrarla; el token caduca a los 30 minutos igualmente.
 */

const keyOf = () => 'jkapp.linkToken.' + window.location.pathname;

/** El token del enlace de esta página: el de la barra si lo trae, si no el guardado. null si no hay. */
export function takeLinkToken() {
    const key = keyOf();
    const fromLink = new URLSearchParams(window.location.hash.slice(1)).get('confirmation');
    window.history.replaceState(null, '', window.location.pathname);
    if (fromLink) {
        // Un enlace nuevo manda sobre el guardado.
        window.sessionStorage.setItem(key, fromLink);
        return fromLink;
    }
    return window.sessionStorage.getItem(key);
}

/** Para cuando el token ya se gastó o el servidor dijo que no vale. */
export function forgetLinkToken() {
    window.sessionStorage.removeItem(keyOf());
}
