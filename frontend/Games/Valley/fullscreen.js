/**
 * El botón "Pantalla completa": pone a pantalla completa el escenario entero (el lienzo, los botones y el joystick) con
 * la API del navegador, y lo devuelve a la página. Sale en todos los dispositivos (decidido así), salvo donde el navegador
 * no lo permite para algo que no sea un vídeo (el iPhone): ahí el botón no aparece. El texto dice lo que hará al pulsarlo.
 */

/**
 * `stage`: lo que se pone a pantalla completa; `onChange()`: se llama al entrar y al salir (el motor tiene que ajustar su
 * resolución al tamaño nuevo); `doc`: el documento (en los tests, uno de mentira).
 */
export function bindFullscreen(button, stage, onChange, doc = window.document) {
    if (!doc.fullscreenEnabled || typeof stage.requestFullscreen !== 'function') return;
    const show = () => {
        button.textContent = doc.fullscreenElement === stage ? 'Salir de pantalla completa' : 'Pantalla completa';
    };
    show();

    button.addEventListener('click', () => {
        // Si el navegador lo niega (p. ej. sin un gesto del usuario), no pasa nada: se sigue jugando en la página.
        const request = doc.fullscreenElement === stage ? doc.exitFullscreen() : stage.requestFullscreen();
        request?.catch?.(() => {});
    });
    doc.addEventListener('fullscreenchange', () => {
        show();
        onChange();
    });
    button.hidden = false;
}
