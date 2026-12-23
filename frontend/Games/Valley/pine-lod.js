/**
 * Qué pinos se dibujan detallados y cuáles como cono: los que quedan a menos de `radius` metros de la cámara, detallados
 * (pines.js); el resto, conos baratos. La lista se rehace cuando la cámara se mueve PINE_LOD_STEP metros, no en cada
 * fotograma. Puro: se prueba en Node (tests/frontend/valley-pines.test.mjs).
 */

/** Metros que tiene que moverse la cámara para rehacer la lista. */
export const PINE_LOD_STEP = 4;

/** Los índices de los pinos cercanos y de los lejanos a (x, z). */
export function splitTrees(treeList, x, z, radius) {
    const near = [], far = [];
    treeList.forEach((tree, index) => (Math.hypot(tree.x - x, tree.z - z) < radius ? near : far).push(index));
    return { near, far };
}

/** Si la cámara se ha movido lo bastante desde la última lista (o no hay ninguna todavía). */
export function lodMoved(last, x, z) {
    return !last || Math.hypot(x - last.x, z - last.z) >= PINE_LOD_STEP;
}
