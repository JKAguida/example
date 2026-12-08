import { fetchAPI } from "../../shared/api.js";
import { validations, validateField, isEquals } from "../../shared/form-validations.js"
import { toast } from "../../shared/toast.js";
import { takeLinkToken, forgetLinkToken } from "../../shared/link-token.js";


window.document.addEventListener('DOMContentLoaded', init);
// Si se abre otro enlace del correo en esta misma pestaña solo cambia lo que va tras "#", y el navegador no
// recarga la página por eso. Se recarga aquí, para que ese token también se lea y se quite de la barra.
window.addEventListener('hashchange', () => window.location.reload());

let spinner = null;
let confirmContainer = null;
let confirmMsg = null;
let form = null;
let resetForm = {};

async function init() {
    console.log("[DEBUG]: reset-password loaded.");
    spinner = window.document.getElementById('spinner');
    confirmContainer = window.document.getElementById('confirm-container');
    confirmMsg = window.document.getElementById('confirm-msg');
    form = window.document.getElementById("form");
    resetForm = {
        rawPassword: {
            element: window.document.getElementById("rawPassword"),
            validations: [validations.NOT_NULL, validations.MIN_LENGTH],
            options: [null, { min: 8 }],
            msgs: ["La nueva contraseña no puede ir vacía", "La contraseña debe tener al menos 8 caracteres"]
        },
        repeatRawPassword: {
            element: window.document.getElementById("rawPasswordRepeat"),
            validations: [validations.NOT_NULL],
            msgs: ["Este campo no puede ir vacío"]
        }
    }
    const confirmation = takeLinkToken();
    const isValid = await validateTokenAndShowResult(confirmation);
    if (isValid) {
        setupFormSubmit(confirmation);
    }
}

async function validateTokenAndShowResult(confirmation) {
    if (!confirmation) {
        spinner.classList.add("hidden");
        confirmMsg.innerText = "No se encontró el token de confirmación.";
        redirectTo("/Auth/RecoverAccount/recover.html");
        return false;
    }

    // El token va en el cuerpo, no en la URL: el servidor escribe la URL entera en su registro de accesos.
    const response = await fetchAPI('/auth/verify-reset-token', { confirmation }, 'POST');
    spinner.classList.add("hidden");
    confirmMsg.innerText = response.data?.msg || response.error;

    if (response.ok) {
        setTimeout(() => {
            confirmContainer.classList.add("hidden");
            form.classList.remove("hidden");
        }, 2500);
        return true;
    }
    // Un 401 es un enlace que no vale (no existe o caducó). Sin respuesta del servidor no se sabe: el token
    // se queda y una recarga lo vuelve a intentar.
    if (response.status === 401) forgetLinkToken();
    redirectTo("/Auth/RecoverAccount/recover.html");
    return false;
}

function setupFormSubmit(token) {
    let btnSubmit = window.document.getElementById("reset-pwd-btn");
    btnSubmit.addEventListener("click", async (ev) => {
        ev.preventDefault();
        validateFormFields();
        if ([...form.getElementsByClassName("error")].length > 0) return;
        const dataToSend = {
            confirmation: token,
            rawPassword: resetForm.rawPassword.element.value
        }
        spinner.classList.remove("hidden");
        form.classList.add("hidden");
        //console.log("[DEBUG_DATA_TO_SEND]: ", dataToSend);
        const response = await fetchAPI('/auth/reset-password', dataToSend, "POST");
        if (!response.ok) {
            toast(null, "error", response.data?.msg || response.error);
        }
        if (!response.ok && response.status) {
            if (response.status === 401) {
                forgetLinkToken();
                setTimeout(() => {
                    redirectTo("/Auth/RecoverAccount/recover.html");
                }, 3000);
            }
        }

        if (response.ok && response.status) {
            forgetLinkToken();
            toast(null, "success", response.data.msg);
            form.reset();
            setTimeout(() => {
                window.location.replace("/Auth/Login/login.html");
            }, 2500)
        }
        spinner.classList.add("hidden");
        form.classList.remove("hidden");

    })
}

function validateFormFields() {
    Object.entries(resetForm).forEach(([key, fieldObj]) => {
        validateField(key, fieldObj);
    })
    isEquals(resetForm.rawPassword.element, resetForm.repeatRawPassword.element, "Las contraseñas deben ser iguales");
}

function redirectTo(path, timeout) {
    setTimeout(() => {
        window.location.replace(path);
    }, timeout || 4000)
    return;
}