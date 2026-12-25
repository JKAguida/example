/**
 * Cambiar entre tercera y primera persona: con la tecla V (con el foco en el lienzo) o con el botón "Primera persona"
 * que va sobre él. El botón es un interruptor (aria-pressed) que sigue a la vista, cambie por donde cambie, y servirá
 * igual en el móvil (entrega 4), donde no hay teclas. Tras pulsarlo, el foco vuelve al lienzo para seguir jugando con el
 * teclado.
 */
import { actionFor } from './player-input.js';

/** `view`: la vista de la cámara (createFollowCamera). */
export function bindViewToggle(button, canvas, view) {
    const show = (mode) => button.setAttribute('aria-pressed', String(mode === 'first'));
    show(view.mode);
    view.onChange(show);

    button.addEventListener('click', () => {
        view.toggle();
        canvas.focus({ preventScroll: true });
    });
    canvas.addEventListener('keydown', (event) => {
        if (actionFor(event.code) !== 'view' || event.repeat) return;
        event.preventDefault();
        view.toggle();
    });
    button.hidden = false;
}
