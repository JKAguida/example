/**
 * Las formas sencillas con las que choca la pícara y que no salen de un modelo: un cilindro en el tronco de cada pino y
 * cuatro paredes invisibles en el borde del mundo. Las agujas y las piedras chocan con su propio modelo (physics.js).
 * Puro: se prueba en Node (tests/frontend/valley-player.test.mjs).
 */
import { WORLD } from './terrain.js';

/**
 * Radio del tronco de un pino a escala 1, en metros. El generador (tools/valley-assets/pines.js) le da 0,26 m en la base
 * y la corteza lo abomba algo; las ramas y las agujas no chocan (se atraviesan, como se apartarían).
 */
export const TRUNK_RADIUS = 0.3;
/** Alto del cilindro del tronco a escala 1: hasta donde llega la pícara con la cabeza y un salto. */
export const TRUNK_HEIGHT = 3;
/** A cuántos metros del borde del mundo están las paredes: detrás de las montañas, donde no hay nada que ver. */
const WALL_INSET = 10;
/** Alto de las paredes: más que las montañas del borde (38 m sobre las colinas). */
const WALL_HEIGHT = 120;
/** Grosor de las paredes. */
const WALL_THICKNESS = 2;

/**
 * Un cilindro vertical por pino ({ x, y, z, radius, height }: y es la base), a la escala de cada pino. La base baja con
 * el pino (que se hunde 0,2 m para no flotar en las laderas).
 */
export function trunkColliders(treeList) {
    return treeList.map((tree) => ({
        x: tree.x,
        y: tree.y - 0.2,
        z: tree.z,
        radius: TRUNK_RADIUS * tree.scale,
        height: TRUNK_HEIGHT * tree.scale,
    }));
}

/** Las cuatro paredes del borde, como cajas ({ x, y, z, width, height, depth }: el centro y las medidas). */
export function worldWalls() {
    const reach = WORLD.size / 2 - WALL_INSET;
    const length = WORLD.size;
    const y = WALL_HEIGHT / 2;
    return [
        { x: 0, y, z: reach + WALL_THICKNESS / 2, width: length, height: WALL_HEIGHT, depth: WALL_THICKNESS },
        { x: 0, y, z: -reach - WALL_THICKNESS / 2, width: length, height: WALL_HEIGHT, depth: WALL_THICKNESS },
        { x: reach + WALL_THICKNESS / 2, y, z: 0, width: WALL_THICKNESS, height: WALL_HEIGHT, depth: length },
        { x: -reach - WALL_THICKNESS / 2, y, z: 0, width: WALL_THICKNESS, height: WALL_HEIGHT, depth: length },
    ];
}
