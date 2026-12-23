/**
 * Lee los .glb que escribe el generador de modelos (tools/valley-assets/): de cada malla, su nombre, sus `extras` y sus
 * atributos como arrays tipados, listos para Babylon. No es un cargador glTF general (no hay escenas, animaciones ni
 * materiales): para eso está el cargador de Babylon, que se usará con la pícara.
 *
 * Por qué no el cargador de Babylon para las rocas: convierte de la mano derecha de glTF a la izquierda de Babylon
 * colgando las mallas de un nodo raíz con escala negativa, y eso complica las instancias finas y la posición del
 * cristal. Leyendo los números tal cual, la roca sale reflejada (da igual en una roca generada) y las coordenadas de
 * `extras` valen sin convertir; solo hay que invertir el sentido de los triángulos (lo hace rock-models.js).
 * Puro: se prueba en Node (tests/frontend/valley-rocks.test.mjs).
 */
const GLB_MAGIC = 0x46546c67;
const ARRAYS = { 5126: Float32Array, 5125: Uint32Array, 5123: Uint16Array, 5121: Uint8Array };
const SIZE = { SCALAR: 1, VEC2: 2, VEC3: 3, VEC4: 4 };

/**
 * Las mallas de un .glb: { meshName: { extras, material, attributes: { POSITION, NORMAL, COLOR_0… }, indices, image? } }.
 * `image`: los bytes del PNG de la textura de su material, si tiene (el follaje de los pinos).
 */
export function parseGlb(arrayBuffer) {
    const view = new DataView(arrayBuffer);
    if (view.getUint32(0, true) !== GLB_MAGIC) throw new Error('parseGlb: no es un .glb');
    const jsonLength = view.getUint32(12, true);
    const json = JSON.parse(new TextDecoder().decode(new Uint8Array(arrayBuffer, 20, jsonLength)));
    const binStart = 20 + jsonLength + 8;

    const accessor = (index) => {
        const a = json.accessors[index];
        const bufferView = json.bufferViews[a.bufferView];
        const Type = ARRAYS[a.componentType];
        // slice: una copia alineada y propia (el .glb entero se puede liberar).
        const offset = binStart + (bufferView.byteOffset ?? 0) + (a.byteOffset ?? 0);
        return new Type(arrayBuffer.slice(offset, offset + a.count * SIZE[a.type] * Type.BYTES_PER_ELEMENT));
    };

    const image = (materialIndex) => {
        const textureIndex = json.materials?.[materialIndex]?.pbrMetallicRoughness?.baseColorTexture?.index;
        if (textureIndex === undefined) return undefined;
        const bufferView = json.bufferViews[json.images[json.textures[textureIndex].source].bufferView];
        const offset = binStart + (bufferView.byteOffset ?? 0);
        return new Uint8Array(arrayBuffer.slice(offset, offset + bufferView.byteLength));
    };

    const meshes = {};
    for (const node of json.nodes) {
        if (node.mesh === undefined) continue;
        const primitive = json.meshes[node.mesh].primitives[0];
        const attributes = {};
        for (const [name, index] of Object.entries(primitive.attributes)) attributes[name] = accessor(index);
        meshes[node.name] = {
            extras: node.extras ?? {},
            material: json.materials?.[primitive.material]?.name,
            attributes,
            indices: accessor(primitive.indices),
            image: image(primitive.material),
        };
    }
    return meshes;
}
