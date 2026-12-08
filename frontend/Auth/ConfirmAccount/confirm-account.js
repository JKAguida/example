import { fetchAPI } from "../../shared/api.js";

window.document.addEventListener('DOMContentLoaded', init);
// Si se abre otro enlace del correo en esta misma pestaña solo cambia lo que va tras "#", y el navegador no
// recarga la página por eso. Se recarga aquí, para que ese token también se lea y se quite de la barra.
window.addEventListener('hashchange', () => window.location.reload());

function init() {
    console.log("[DEBUG]: confirm-account loaded.");
    handleConfirmAccount();
}

async function handleConfirmAccount() {
    let spinner = window.document.getElementById('spinner');
    let confirmMsg = window.document.getElementById('confirm-msg');
    const confirmation = takeTokenFromHash();

    if (!confirmation) {
        spinner.remove();
        confirmMsg.innerText = "No se encontró el token de confirmación.";
        return;
    }
    // El token va en el cuerpo, no en la URL: el servidor escribe la URL entera en su registro de accesos.
    const response = await fetchAPI('/auth/confirm', { confirmation }, 'POST');

    if (!response.ok && !response.status) {
        spinner.remove();
        confirmMsg.innerText = response.error;
        return;
    }

    if (response) {
        spinner.remove();
        confirmMsg.innerText = response.data.msg;
        if (response.ok) {
            setTimeout(() => {
                window.location.replace("/Auth/Login/login.html");
            }, 4000);
        } else if (!response.ok && response.status === 401) {
            setTimeout(() => {
                window.location.replace("/Auth/ResendConfirmAccountToken/resendConfirmAccountToken.html");
            }, 4000);
        }
        return;
    }
}

/**
 * El enlace del correo trae el token tras "#" (...confirm-account.html#confirmation=<token>). El navegador
 * no manda esa parte al servidor, así que el token no queda en ningún registro de accesos. Se lee y se
 * quita de la barra de direcciones enseguida, para que no se quede a la vista ni viaje con la URL si
 * alguien la copia. Devuelve null si el enlace no lo trae.
 *
 * Desde ese momento el token solo vive en la memoria de esta página: si se recarga (por ejemplo, tras un
 * fallo de red), hay que volver a abrir el enlace del correo.
 */
function takeTokenFromHash() {
    const params = new URLSearchParams(window.location.hash.slice(1));
    window.history.replaceState(null, '', window.location.pathname);
    return params.get('confirmation');
}