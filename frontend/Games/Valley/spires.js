/**
 * Las agujas de roca con su cristal. La roca es un modelo generado (assets/spires.glb, de tools/valley-assets/): un anillo
 * de columnas fundidas, con estratos, grietas y un talud en la base, que abraza un hueco hexagonal. Hay cuatro variantes y
 * cada aguja usa una, girada y a la escala que pide su radio; las copias de una variante son instancias finas (un dibujo
 * por variante). El cristal (crystals.js) nace en ese hueco, el encaje que el modelo trae marcado (`socket`), y sube
 * bastante por encima de la roca, como en la imagen de referencia.
 */
import { createCrystals } from './crystals.js';
import { heightAt } from './terrain.js';
import { placeRocks, rockMaterial, rockMesh } from './rock-models.js';

/**
 * spireModels y crystalModels: las piezas de spires.glb y crystals.glb (parseGlb). Devuelve las mallas de roca y de
 * cristal y, para la física, cada variante con dónde va cada copia (`colliders`).
 */
export function createSpires(scene, palette, spireList, { spireModels, crystalModels }, BABYLON) {
    const variants = Object.keys(spireModels).sort();
    const material = rockMaterial('spire-rock-material', scene, BABYLON, { tileSize: 5 });
    const rocks = [];
    const crystalList = [];
    const colliders = []; // lo que necesita la física (physics.js): la pieza y dónde va cada copia

    variants.forEach((name, variant) => {
        // Las agujas se reparten las variantes por turno: con seis agujas, las cuatro salen y ninguna más de dos veces.
        const mine = spireList.filter((_, index) => index % variants.length === variant);
        if (mine.length === 0) return;
        const model = spireModels[name];
        const { footprint, socket, height } = model.extras;
        const mesh = rockMesh(name, model, palette, material, scene, BABYLON);
        const placements = mine.map((spire) => {
            // El radio del modelo lo marca su talud, bajo y ancho: se deja que pase un 30 % del radio que el reparto le
            // reservó (los pinos guardan 5 m más y las matas que queden debajo no se ven), y así las agujas no encogen.
            const scale = (spire.radius * 1.3) / footprint;
            // La base va a la altura más baja del suelo bajo la aguja: el talud del modelo, enterrado, tapa la ladera.
            const ground = Math.min(...Array.from({ length: 8 }, (_, k) => heightAt(
                spire.x + Math.cos(k * Math.PI / 4) * spire.radius * 0.85,
                spire.z + Math.sin(k * Math.PI / 4) * spire.radius * 0.85,
            )));
            return { x: spire.x, y: ground - 0.5, z: spire.z, scale, rotation: spire.rotation };
        });
        const matrices = placeRocks(mesh, placements, BABYLON);
        rocks.push(mesh);
        colliders.push({ name, model, placements });

        mine.forEach((spire, i) => {
            const { scale } = placements[i];
            const base = BABYLON.Vector3.TransformCoordinates(
                new BABYLON.Vector3(socket.center[0], socket.floor, socket.center[1]), matrices[i]);
            // Entre 1,5 y 2,1 veces lo alto de la roca: el alto del reparto (24 a 46 m) solo elige dentro de ese margen.
            const share = Math.min(Math.max((spire.crystalHeight - 24) / 22, 0), 1);
            crystalList.push({
                x: base.x,
                y: base.y,
                z: base.z,
                radius: socket.radius * scale,
                height: height * scale * (1.5 + 0.6 * share),
                rotation: spire.rotation,
            });
        });
    });

    const crystals = createCrystals(scene, palette, { crystalList, crystalModels }, BABYLON);
    return { rocks, crystals, colliders };
}
