/**
 * Escritor de glTF 2.0 binario (.glb), sin dependencias: lo justo para los modelos del valle. Mallas con sus atributos
 * (POSITION, NORMAL, COLOR_0, TEXCOORD_0…), una "ranura" de material por malla y texturas PNG embebidas. Se prueba en
 * Node (tests/frontend/valley-assets.test.mjs) y se carga en Babylon con el cargador glTF de frontend/lib/babylon/.
 *
 * Los materiales no llevan color: son blancos y mates, con un nombre (roca, tronco, agujas…). El juego los busca por ese
 * nombre al cargar y los pinta con la paleta de valley.css, que sigue siendo el único sitio de los colores del valle.
 */

const COMPONENT = new Map([
    [Float32Array, 5126],
    [Uint32Array, 5125],
    [Uint16Array, 5123],
    [Uint8Array, 5121],
]);
const SIZE = { SCALAR: 1, VEC2: 2, VEC3: 3, VEC4: 4 };
const ARRAY_BUFFER = 34962;
const ELEMENT_ARRAY_BUFFER = 34963;
const GLB_MAGIC = 0x46546c67; // "glTF"
const CHUNK_JSON = 0x4e4f534a;
const CHUNK_BIN = 0x004e4942;

const align4 = (n) => (n + 3) & ~3;

/**
 * El .glb de un modelo.
 *
 * - meshes: [{ name, material, attributes: { POSITION: { array, type }, ... }, indices, extras?, translation? }].
 *   Cada malla va en su propio nodo con el mismo nombre. `type` es 'VEC3', 'VEC4'…; el tipo de componente sale de la clase
 *   del array (Float32Array, Uint8Array…), y los enteros de color y de coordenadas de textura van normalizados.
 * - materials: [{ name, texture?, alphaCutoff?, doubleSided? }]. Con alphaCutoff, la transparencia es de recorte (MASK).
 * - textures: [{ png (Buffer), repeat? }], a las que un material apunta por índice en `texture`.
 */
export function writeGlb({ meshes, materials, textures = [] }) {
    const views = [];
    const accessors = [];
    const chunks = [];
    let offset = 0;

    function addView(bytes, target) {
        offset = align4(offset);
        const view = { buffer: 0, byteOffset: offset, byteLength: bytes.byteLength };
        if (target) view.target = target;
        chunks.push({ offset, bytes: Buffer.from(bytes.buffer, bytes.byteOffset, bytes.byteLength) });
        offset += bytes.byteLength;
        views.push(view);
        return views.length - 1;
    }

    function addAccessor(name, { array, type }, target) {
        const componentType = COMPONENT.get(array.constructor);
        if (!componentType) throw new Error(`writeGlb: tipo de array no admitido en ${name}`);
        const size = SIZE[type];
        if (array.length % size !== 0) throw new Error(`writeGlb: ${name} no tiene un número entero de ${type}`);
        const accessor = { bufferView: addView(array, target), componentType, count: array.length / size, type };
        if (componentType !== 5126 && (name.startsWith('COLOR_') || name.startsWith('TEXCOORD_'))) accessor.normalized = true;
        if (name === 'POSITION') {
            // glTF exige los límites de las posiciones (los cargadores los usan para la caja de la malla).
            const min = [Infinity, Infinity, Infinity], max = [-Infinity, -Infinity, -Infinity];
            for (let i = 0; i < array.length; i += 3) {
                for (let k = 0; k < 3; k++) {
                    min[k] = Math.min(min[k], array[i + k]);
                    max[k] = Math.max(max[k], array[i + k]);
                }
            }
            accessor.min = min;
            accessor.max = max;
        }
        accessors.push(accessor);
        return accessors.length - 1;
    }

    const gltfMeshes = meshes.map((mesh) => {
        const count = mesh.attributes.POSITION.array.length / 3;
        const attributes = {};
        for (const [name, attribute] of Object.entries(mesh.attributes)) {
            if (attribute.array.length / SIZE[attribute.type] !== count) throw new Error(`writeGlb: ${mesh.name}.${name} no tiene un valor por vértice`);
            attributes[name] = addAccessor(name, attribute, ARRAY_BUFFER);
        }
        let maxIndex = 0;
        for (const i of mesh.indices) maxIndex = Math.max(maxIndex, i);
        if (maxIndex >= count) throw new Error(`writeGlb: ${mesh.name} tiene un índice fuera de sus vértices`);
        const IndexArray = count > 65535 ? Uint32Array : Uint16Array;
        const indices = addAccessor('indices', { array: IndexArray.from(mesh.indices), type: 'SCALAR' }, ELEMENT_ARRAY_BUFFER);
        const material = materials.findIndex((m) => m.name === mesh.material);
        if (material < 0) throw new Error(`writeGlb: ${mesh.name} usa el material ${mesh.material}, que no está en la lista`);
        return { name: mesh.name, primitives: [{ attributes, indices, material }] };
    });

    const images = textures.map(({ png }) => ({ bufferView: addView(png), mimeType: 'image/png' }));
    const samplers = textures.map(({ repeat = true }) => ({
        magFilter: 9729, // LINEAR
        minFilter: 9987, // LINEAR_MIPMAP_LINEAR
        wrapS: repeat ? 10497 : 33071, // REPEAT o CLAMP_TO_EDGE
        wrapT: repeat ? 10497 : 33071,
    }));

    const json = {
        asset: { version: '2.0', generator: 'valley-assets (tools/valley-assets/)' },
        scene: 0,
        scenes: [{ nodes: meshes.map((_, i) => i) }],
        nodes: meshes.map((mesh, i) => {
            const node = { name: mesh.name, mesh: i };
            if (mesh.translation) node.translation = mesh.translation;
            if (mesh.extras) node.extras = mesh.extras;
            return node;
        }),
        meshes: gltfMeshes,
        materials: materials.map((m) => {
            const material = {
                name: m.name,
                pbrMetallicRoughness: { baseColorFactor: [1, 1, 1, 1], metallicFactor: 0, roughnessFactor: 1 },
            };
            if (m.texture !== undefined) material.pbrMetallicRoughness.baseColorTexture = { index: m.texture };
            if (m.alphaCutoff !== undefined) {
                material.alphaMode = 'MASK';
                material.alphaCutoff = m.alphaCutoff;
            }
            if (m.doubleSided) material.doubleSided = true;
            return material;
        }),
        accessors,
        bufferViews: views,
        buffers: [{ byteLength: align4(offset) }],
    };
    if (textures.length > 0) {
        json.images = images;
        json.samplers = samplers;
        json.textures = textures.map((_, i) => ({ source: i, sampler: i }));
    }

    const bin = Buffer.alloc(align4(offset));
    for (const { offset: at, bytes } of chunks) bytes.copy(bin, at);
    const jsonBytes = Buffer.from(JSON.stringify(json), 'utf8');
    const jsonChunk = Buffer.alloc(align4(jsonBytes.length), 0x20); // el relleno del JSON son espacios
    jsonBytes.copy(jsonChunk);

    const out = Buffer.alloc(12 + 8 + jsonChunk.length + 8 + bin.length);
    out.writeUInt32LE(GLB_MAGIC, 0);
    out.writeUInt32LE(2, 4);
    out.writeUInt32LE(out.length, 8);
    out.writeUInt32LE(jsonChunk.length, 12);
    out.writeUInt32LE(CHUNK_JSON, 16);
    jsonChunk.copy(out, 20);
    const binAt = 20 + jsonChunk.length;
    out.writeUInt32LE(bin.length, binAt);
    out.writeUInt32LE(CHUNK_BIN, binAt + 4);
    bin.copy(out, binAt + 8);
    return out;
}

/** Lee un .glb (el JSON y el bloque binario): lo usan los tests y el resumen del generador. */
export function readGlb(bytes) {
    if (bytes.readUInt32LE(0) !== GLB_MAGIC) throw new Error('readGlb: no es un .glb');
    const jsonLength = bytes.readUInt32LE(12);
    const json = JSON.parse(bytes.subarray(20, 20 + jsonLength).toString('utf8'));
    const binAt = 20 + jsonLength;
    const bin = bytes.length > binAt ? bytes.subarray(binAt + 8, binAt + 8 + bytes.readUInt32LE(binAt)) : Buffer.alloc(0);
    return { json, bin };
}
