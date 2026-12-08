import { fetchAPI } from "../../shared/api.js";
import { validations, validateField } from "../../shared/form-validations.js";
import { toast } from "../../shared/toast.js";

window.document.addEventListener('DOMContentLoaded', init);
// Si se abre otro enlace del correo en esta misma pestaña solo cambia lo que va tras "#", y el navegador no
// recarga la página por eso. Se recarga aquí, para que ese token también se lea y se quite de la barra.
window.addEventListener('hashchange', () => window.location.reload());

let spinner = null;
let confirmContainer = null;
let confirmMsg = null;
let form = null;
let passwordField = null;

function init() {
    console.log("[DEBUG]: confirm-account loaded.");
    spinner = window.document.getElementById('spinner');
    confirmContainer = window.document.getElementById('confirm-container');
    confirmMsg = window.document.getElementById('confirm-msg');
    form = window.document.getElementById('form');
    passwordField = {
        element: window.document.getElementById('rawPassword'),
        validations: [validations.NOT_NULL],
        msgs: ["Escribe la contraseña con la que te registraste"]
    };

    const confirmation = takeTokenFromHash();
    if (!confirmation) {
        showMessage("No se encontró el token de confirmación.");
        return;
    }
    // Confirmar pide también la contraseña de la cuenta: el enlace solo prueba que se tiene el buzón, y la
    // contraseña pudo elegirla otra persona que registró este email. Quien no la conoce la recupera.
    form.classList.remove("hidden");
    passwordField.element.focus();
    form.addEventListener('submit', (ev) => {
        ev.preventDefault();
        confirmAccount(confirmation);
    });
}

async function confirmAccount(confirmation) {
    validateField('rawPassword', passwordField);
    if ([...form.getElementsByClassName("error")].length > 0) return;

    spinner.classList.remove("hidden");
    form.classList.add("hidden");
    // El token va en el cuerpo, no en la URL: el servidor escribe la URL entera en su registro de accesos.
    const response = await fetchAPI('/auth/confirm', { confirmation, rawPassword: passwordField.element.value }, 'POST');
    spinner.classList.add("hidden");

    if (response.ok) {
        showMessage(response.data.msg);
        setTimeout(() => window.location.replace("/Auth/Login/login.html"), 4000);
        return;
    }

    // La contraseña no es la de la cuenta: el enlace sigue sirviendo, así que se puede volver a intentar.
    // Servidor caído o respuesta ilegible: tampoco se gastó nada.
    if (!response.status || response.data?.code === "BAD_CREDENTIALS") {
        toast(null, "error", response.data?.msg || response.error);
        form.classList.remove("hidden");
        passwordField.element.select();
        return;
    }

    // El enlace no vale (no existe, es de otro flujo o caducó): se pide otro correo.
    showMessage(response.data?.msg || response.error);
    if (response.status === 401) {
        setTimeout(() => window.location.replace("/Auth/ResendConfirmAccountToken/resendConfirmAccountToken.html"), 4000);
    }
}

function showMessage(msg) {
    confirmMsg.innerText = msg;
    confirmContainer.classList.remove("hidden");
}

/**
 * El enlace del correo trae el token tras "#" (...confirm-account.html#confirmation=<token>). El navegador
 * no manda esa parte al servidor, así que el token no queda en ningún registro de accesos. Se lee y se
 * quita de la barra de direcciones enseguida, para que no se quede a la vista ni viaje con la URL si
 * alguien la copia. Devuelve null si el enlace no lo trae.
 *
 * Desde ese momento el token solo vive en la memoria de esta página: si se recarga, hay que volver a
 * abrir el enlace del correo.
 */
function takeTokenFromHash() {
    const params = new URLSearchParams(window.location.hash.slice(1));
    window.history.replaceState(null, '', window.location.pathname);
    return params.get('confirmation');
}
