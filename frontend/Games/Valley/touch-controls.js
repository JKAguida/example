/**
 * Los controles táctiles del valle, solo en móviles (decidido así): un joystick en la mitad izquierda que aparece donde
 * baja el pulgar (en reposo, un círculo tenue abajo a la izquierda indica dónde va) y el botón "Saltar" abajo a la
 * derecha. Empujar poco anda, más despacio cuanto menos; llevar el pulgar al borde corre (player-input.js).
 *
 * La zona del joystick es una capa de HTML sobre la mitad izquierda del lienzo: los dedos que caen ahí no llegan a
 * Babylon, así que no giran la cámara, y un dedo en el joystick y otro mirando no se toman por un pellizco. La mitad
 * derecha sigue siendo de la cámara (arrastrar mira; el pellizco acerca o aleja en tercera persona). Las cuentas del
 * joystick son puras (touch-stick.js).
 */
import { knobOffset, stickVector } from './touch-stick.js';

/**
 * Engancha y muestra los controles. `zone`: la capa de la mitad izquierda, con el joystick (`stick`, y dentro su botón
 * `knob`); `jumpButton`: el botón de saltar. `onStick(push)` recibe el empuje ({ x, y, amount }, o null al soltar) y
 * `onJump()`, cada salto.
 */
export function bindTouchControls({ zone, stick, knob, jumpButton }, { onStick, onJump }) {
    let active = null; // { id, origin }: el dedo que lleva el joystick (solo uno)

    const place = (origin) => {
        // El joystick se centra en el pulgar; en reposo vuelve a su sitio (lo pone el CSS).
        stick.style.left = origin ? `${origin.x}px` : '';
        stick.style.top = origin ? `${origin.y}px` : '';
        stick.classList.toggle('valley__stick--active', Boolean(origin));
    };
    const moveKnob = (offset) => {
        knob.style.transform = offset ? `translate(${offset.x}px, ${offset.y}px)` : '';
    };
    const local = (event) => {
        const box = zone.getBoundingClientRect();
        return { x: event.clientX - box.left, y: event.clientY - box.top };
    };
    const release = (event) => {
        if (!active || event.pointerId !== active.id) return;
        active = null;
        place(null);
        moveKnob(null);
        onStick(null);
    };

    zone.addEventListener('pointerdown', (event) => {
        if (active) return; // un segundo dedo en la zona no cambia el joystick
        event.preventDefault();
        // Sin setPointerCapture: con el dedo, el navegador ya manda el resto del toque al elemento donde empezó.
        active = { id: event.pointerId, origin: local(event) };
        place(active.origin);
        moveKnob(null);
        onStick(null);
    });
    zone.addEventListener('pointermove', (event) => {
        if (!active || event.pointerId !== active.id) return;
        event.preventDefault();
        const point = local(event);
        moveKnob(knobOffset(active.origin, point));
        onStick(stickVector(active.origin, point));
    });
    zone.addEventListener('pointerup', release);
    zone.addEventListener('pointercancel', release);

    // Al bajar el dedo, no al soltarlo (el clic llega tarde para un salto). El clic queda para quien lo activa con un
    // teclado o un lector de pantalla (sin puntero: detail es 0).
    jumpButton.addEventListener('pointerdown', (event) => {
        event.preventDefault();
        onJump();
    });
    jumpButton.addEventListener('click', (event) => {
        if (event.detail === 0) onJump();
    });

    zone.hidden = false;
    jumpButton.hidden = false;
}
