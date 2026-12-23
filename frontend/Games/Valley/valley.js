import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { createWorld } from "./world.js";

const canvas = window.document.getElementById('valley-canvas');
const status = window.document.getElementById('valley-status');

init();

async function init() {
    const session = await me();
    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo comprobar tu sesión. Intenta de nuevo más tarde.');
        status.textContent = 'No se pudo comprobar tu sesión.';
        return;
    }
    if (session.state !== 'ok') return;

    // Sin WebGL (navegador antiguo o aceleración desactivada) Babylon lanza al crear el motor.
    if (!window.BABYLON || !window.BABYLON.Engine.isSupported()) {
        status.textContent = 'Tu navegador no puede mostrar gráficos 3D (WebGL).';
        return;
    }

    let world;
    try {
        world = await createWorld(canvas);
    } catch (error) {
        // Lo más probable: no llegaron los modelos de las rocas (assets/*.glb).
        console.error(error);
        status.textContent = 'No se pudo cargar el valle. Intenta de nuevo más tarde.';
        return;
    }
    const { engine, scene } = world;
    // El lienzo cambia de tamaño con la ventana (y al girar el móvil): el motor ajusta su resolución.
    window.addEventListener('resize', () => engine.resize());
    // El aviso se quita cuando los shaders (cielo, agua, brillo) están compilados y se ve el valle entero.
    await scene.whenReadyAsync();
    status.remove();
}
