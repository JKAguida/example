import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";

init();

async function init() {
    const session = await me();

    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo cargar tu perfil. Intenta de nuevo más tarde.');
    }
}
