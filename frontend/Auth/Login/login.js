import { validations, validateField } from "../../shared/form-validations.js";
import { fetchAPI, hasSession, ACCESS_TOKEN_KEY, clearProfileCached } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { errorMessage } from "../../shared/error-message.js";

window.document.addEventListener('DOMContentLoaded', init);

/** A dónde va quien tiene sesión: al terminar el login o al abrir esta página con una sesión viva. */
const HOME_PAGE = "/Auth/Me/me.html";

let loginForm = null;
let spinner = null;

function init() {
    redirectIfSession();
    console.log("[DEBUG]: login loaded");
    spinner = window.document.getElementById('spinner');
    spinner.classList.add('hidden');
    loginForm = {
        email: {
            element: window.document.getElementById('email'),
            validations: [validations.NOT_NULL, validations.IS_EMAIL],
            msgs: ["El email no puede ir vacío.", "Esto no parece un email."]
        },
        rawPassword: {
            element: window.document.getElementById('rawPassword'),
            validations: [validations.NOT_NULL],
            msgs: ["La contraseña no puede ir vacía."]
        }
    }
    handleSubmit();
}

// Guard del login: quien ya tiene sesión va directo a la app. Sin `await` en init() a propósito,
// para que el formulario quede listo sin esperar la respuesta del servidor.
async function redirectIfSession() {
    if (await hasSession()) {
        window.location.replace(HOME_PAGE);
    }
}

function handleSubmit() {
    let form = window.document.getElementById('form');
    let btnSubmit = window.document.getElementById('login-btn');

    btnSubmit.addEventListener('click', async (ev) => {
        ev.preventDefault();
        validateForm();
        if ([...form.getElementsByClassName("error")].length > 0) {
            return;
        }
        const dataToSend = {
            email: loginForm.email.element.value,
            rawPassword: loginForm.rawPassword.element.value
        }
        //console.log("[DEBUG_DATA]: Data to send..." + JSON.stringify(dataToSend));
        form.classList.add('hidden');
        spinner.classList.remove('hidden');

        const response = await fetchAPI('/auth/login', dataToSend, 'POST');

        if (!response.ok && !response.status) {
            toast(null, 'error', response.error);
        }

        if (!response.ok && response.status) {
            toast(null, 'error', errorMessage(response.data));
            if (response.data.code === 'NOT_VERIFIED') {
                if(!window.document.getElementById("btn-resend-email")){
                    const link = document.createElement('a');
                    link.id = "btn-resend-email";
                    link.href = '/Auth/ResendConfirmAccountToken/resendConfirmAccountToken.html';
                    link.textContent = '¿No recibiste ningún email? Solicita un nuevo email de confirmación.';
                    link.classList.add("form__links--link");
                    form.insertAdjacentElement('beforeend', link);
                }
            }

        }

        if (response.ok && response.status) {
            form.reset();
            window.sessionStorage.setItem(ACCESS_TOKEN_KEY, response.data.data.accessToken);
            clearProfileCached()
            // Con `return` el spinner sigue a la vista mientras carga la app, en vez de volver a mostrar el formulario.
            window.location.replace(HOME_PAGE);
            return;
        }
        form.classList.remove('hidden');
        spinner.classList.add('hidden');
        //console.log(response);
    })
}

function validateForm() {
    Object.entries(loginForm).forEach(([key, fieldObj]) => {
        //console.log(fieldObj);
        validateField(key, fieldObj);
    })
}