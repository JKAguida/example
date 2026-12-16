import { toast } from "../../shared/toast.js";
import { validations, validateField } from "../../shared/form-validations.js";
import { fetchAPI } from "../../shared/api.js"
import { errorMessage } from "../../shared/error-message.js";

window.document.addEventListener('DOMContentLoaded', init);

let resendForm = null
let spinner = null;

function init() {
    console.log("[DEBUG]: RESEND SCRIPT LOADED");
    spinner = window.document.getElementById("spinner");
    spinner.classList.add("hidden");
    resendForm = {
        email: {
            element: window.document.getElementById("email"),
            validations: [validations.NOT_NULL, validations.IS_EMAIL],
            msgs: ["El email no puede ir vacío.", "Esto no parece un email."]
        }
    };

    handleSubmit();
}

function handleSubmit() {
    let form = window.document.getElementById("form");
    let btnSubmit = window.document.getElementById("recover-btn");
    btnSubmit.addEventListener('click', async (ev) => {
        ev.preventDefault();
        validateForm();
        if ([...form.getElementsByClassName("error")].length > 0) return;
        const dataToSend = {
            email: resendForm.email.element.value
        }
        //console.log("[DEBUG_DATA_TO_SEND]: ", dataToSend);
        spinner.classList.remove("hidden");
        form.classList.add("hidden");
        const response = await fetchAPI("/auth/resend-confirm-account", dataToSend, "POST");
        //console.log(response);
        if (!response.ok && !response.status) {
            toast(null, "error", response.error);
        }
        if (!response.ok && response.status!==500) {
            toast(null, "error", errorMessage(response.data));
        }
        if (response.ok) {
            toast(null, "success", response.data.msg);
            form.reset();
            setTimeout(() => {
                window.location.replace("/Auth/Login/login.html");
            }, 3000);
        }
        spinner.classList.add("hidden");
        form.classList.remove("hidden");
    })
}

function validateForm() {
    Object.entries(resendForm).forEach(([key, fieldObj]) => {
        validateField(key, fieldObj);
    })
}
