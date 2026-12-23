import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { createScene } from "./scene.js";

const canvas = window.document.getElementById('scene-canvas');

init();

async function init() {
    const session = await me();
    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo comprobar tu sesión. Intenta de nuevo más tarde.');
        return;
    }
    if (session.state !== 'ok') return;

    // Sin WebGL (navegador antiguo o aceleración desactivada) Babylon lanza al crear el motor.
    if (!window.BABYLON || !window.BABYLON.Engine.isSupported()) {
        toast(null, 'error', 'Tu navegador no puede mostrar gráficos 3D (WebGL).');
        return;
    }

    const engine = createScene(canvas);
    // El lienzo cambia de tamaño con la ventana (y al girar el móvil): el motor ajusta su resolución.
    window.addEventListener('resize', () => engine.resize());
}
