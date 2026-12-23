// La base del generador de modelos del valle (tools/valley-assets/): el PNG, el .glb, surface nets y el ruido 3D de
// frontend/Games/Valley/noise.js. Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-assets.test.mjs`.
import { inflateSync } from 'node:zlib';
import { check, finish, importFresh } from './support/harness.mjs';

const { crc32, encodePng } = await importFresh('tools/valley-assets/png.js');
const { writeGlb, readGlb } = await importFresh('tools/valley-assets/glb.js');
const { surfaceNets, gradientNormals } = await importFresh('tools/valley-assets/surface-nets.js');
const { hash3, valueNoise3, fbm3 } = await importFresh('frontend/Games/Valley/noise.js');

/** Lee de vuelta un PNG de encodePng (RGBA, filtro Sub en cada fila). */
function decodePng(png) {
    const width = png.readUInt32BE(16), height = png.readUInt32BE(20);
    const idat = [];
    for (let at = 8; at < png.length;) {
        const length = png.readUInt32BE(at);
        if (png.toString('ascii', at + 4, at + 8) === 'IDAT') idat.push(png.subarray(at + 8, at + 8 + length));
        at += 12 + length;
    }
    const raw = inflateSync(Buffer.concat(idat));
    const out = new Uint8Array(width * height * 4);
    for (let y = 0; y < height; y++) {
        for (let i = 0; i < width * 4; i++) {
            const left = i >= 4 ? out[y * width * 4 + i - 4] : 0;
            out[y * width * 4 + i] = (raw[y * (width * 4 + 1) + 1 + i] + left) & 0xff;
        }
    }
    return { width, height, pixels: out };
}

console.log('== PNG ==');
{
    check('CRC-32 conocido (el del bloque IEND)', crc32(Buffer.from('IEND', 'ascii')) === 0xae426082);
    const width = 7, height = 5; // ancho impar: filas que no son múltiplo de 4 píxeles
    const pixels = new Uint8Array(width * height * 4).map((_, i) => (i * 37 + (i >> 3)) & 0xff);
    const png = encodePng(width, height, pixels);
    check('empieza con la firma PNG', png.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a])));
    check('  con la cabecera IHDR de RGBA de 8 bits', png.toString('ascii', 12, 16) === 'IHDR' && png[24] === 8 && png[25] === 6);
    const decoded = decodePng(png);
    check('  y se lee de vuelta píxel a píxel', decoded.width === width && decoded.height === height
        && decoded.pixels.every((v, i) => v === pixels[i]));
    let threw = false;
    try { encodePng(2, 2, new Uint8Array(3)); } catch { threw = true; }
    check('rechaza píxeles que no cuadran con el tamaño', threw);
}

console.log('== ruido 3D ==');
{
    let inRange = true, maxJump = 0;
    for (let i = 0; i < 2000; i++) {
        const x = i * 0.137, y = i * 0.071 - 20, z = Math.sin(i) * 9;
        const v = valueNoise3(x, y, z, 5);
        if (!(v >= 0 && v < 1)) inRange = false;
        maxJump = Math.max(maxJump, Math.abs(valueNoise3(x + 0.001, y, z, 5) - v));
    }
    check('valueNoise3 en [0, 1)', inRange);
    check('  continuo (un paso de 0,001 cambia poco)', maxJump < 0.01, String(maxJump));
    check('  en los puntos enteros vale el hash de la rejilla', valueNoise3(3, -2, 7, 9) === hash3(3, -2, 7, 9));
    check('  determinista', valueNoise3(1.3, 2.7, -0.4, 2) === valueNoise3(1.3, 2.7, -0.4, 2));
    check('  la tercera coordenada cuenta', valueNoise3(1.3, 2.7, 0.5, 2) !== valueNoise3(1.3, 2.7, 4.5, 2));
    const f = fbm3(0.4, 1.1, 2.2, { octaves: 5, seed: 3 });
    check('fbm3 en [0, 1) y determinista', f >= 0 && f < 1 && f === fbm3(0.4, 1.1, 2.2, { octaves: 5, seed: 3 }));
}

console.log('== surface nets ==');
{
    const sphere = (x, y, z) => Math.hypot(x, y, z) - 1;
    const cells = 24;
    const bounds = { min: [-1.5, -1.5, -1.5], max: [1.5, 1.5, 1.5] };
    const { positions, indices } = surfaceNets(sphere, bounds, cells);
    const vertexCount = positions.length / 3, triangleCount = indices.length / 3;
    const cellSize = 3 / cells;
    check('una esfera da vértices y triángulos', vertexCount > 100 && triangleCount > 100, `${vertexCount} / ${triangleCount}`);

    let maxError = 0;
    for (let v = 0; v < positions.length; v += 3) maxError = Math.max(maxError, Math.abs(Math.hypot(positions[v], positions[v + 1], positions[v + 2]) - 1));
    check('  los vértices están sobre la superficie (a menos de un cuarto de celda)', maxError < cellSize / 4, maxError.toFixed(4));

    // Cerrada y bien orientada: cada arista la comparten dos triángulos, que la recorren en sentidos opuestos.
    const edges = new Map();
    for (let t = 0; t < indices.length; t += 3) {
        for (let e = 0; e < 3; e++) {
            const key = `${indices[t + e]},${indices[t + (e + 1) % 3]}`;
            edges.set(key, (edges.get(key) ?? 0) + 1);
        }
    }
    let closed = true;
    for (const [key, count] of edges) {
        const [a, b] = key.split(',');
        if (count !== 1 || edges.get(`${b},${a}`) !== 1) closed = false;
    }
    check('  cerrada, sin agujeros ni caras al revés entre vecinas', closed);
    check('  con la topología de una esfera (V − A + C = 2)', vertexCount - edges.size / 2 + triangleCount === 2,
        String(vertexCount - edges.size / 2 + triangleCount));

    let outward = 0;
    const p = (i) => [positions[3 * i], positions[3 * i + 1], positions[3 * i + 2]];
    for (let t = 0; t < indices.length; t += 3) {
        const [a, b, c] = [p(indices[t]), p(indices[t + 1]), p(indices[t + 2])];
        const u = [b[0] - a[0], b[1] - a[1], b[2] - a[2]], w = [c[0] - a[0], c[1] - a[1], c[2] - a[2]];
        const normal = [u[1] * w[2] - u[2] * w[1], u[2] * w[0] - u[0] * w[2], u[0] * w[1] - u[1] * w[0]];
        const centre = [(a[0] + b[0] + c[0]) / 3, (a[1] + b[1] + c[1]) / 3, (a[2] + b[2] + c[2]) / 3];
        if (normal[0] * centre[0] + normal[1] * centre[1] + normal[2] * centre[2] > 0) outward++;
    }
    check('  los triángulos van en sentido antihorario visto desde fuera', outward === triangleCount, `${outward} de ${triangleCount}`);

    const normals = gradientNormals(sphere, positions, cellSize / 2);
    let unitAndOutward = true;
    for (let v = 0; v < normals.length; v += 3) {
        const length = Math.hypot(normals[v], normals[v + 1], normals[v + 2]);
        const radial = (normals[v] * positions[v] + normals[v + 1] * positions[v + 1] + normals[v + 2] * positions[v + 2])
            / Math.hypot(positions[v], positions[v + 1], positions[v + 2]);
        if (Math.abs(length - 1) > 1e-5 || radial < 0.99) unitAndOutward = false;
    }
    check('normales del gradiente: unitarias y hacia fuera', unitAndOutward);

    const box = surfaceNets((x, y, z) => Math.max(Math.abs(x), Math.abs(y), Math.abs(z)) - 2, { min: [-3, -3, -3], max: [3, 3, 3] }, [6, 12, 6]);
    check('admite celdas distintas por eje', box.positions.length > 0 && box.indices.length % 3 === 0);
    check('sin superficie dentro de la caja, malla vacía',
        surfaceNets(() => 1, bounds, 4).positions.length === 0 && surfaceNets(() => -1, bounds, 4).indices.length === 0);
}

console.log('== .glb ==');
{
    const positions = new Float32Array([0, 0, 0, 1, 0, 0, 0, 2, 0, 0, 0, -3]);
    const colors = new Uint8Array([255, 0, 0, 255, 0, 255, 0, 255, 0, 0, 255, 255, 9, 9, 9, 255]);
    const png = encodePng(2, 2, new Uint8Array(16).fill(200));
    const glb = writeGlb({
        meshes: [
            { name: 'pieza', material: 'roca', indices: [0, 1, 2, 0, 2, 3], attributes: { POSITION: { array: positions, type: 'VEC3' }, COLOR_0: { array: colors, type: 'VEC4' } }, extras: { cima: 2 } },
            { name: 'tarjeta', material: 'agujas', indices: [0, 1, 2], translation: [0, 5, 0], attributes: { POSITION: { array: positions.slice(0, 9), type: 'VEC3' }, TEXCOORD_0: { array: new Float32Array(6), type: 'VEC2' } } },
        ],
        materials: [{ name: 'roca' }, { name: 'agujas', texture: 0, alphaCutoff: 0.5, doubleSided: true }],
        textures: [{ png }],
    });
    check('cabecera glTF 2 con la longitud total', glb.readUInt32LE(0) === 0x46546c67 && glb.readUInt32LE(4) === 2 && glb.readUInt32LE(8) === glb.length);
    check('  todo alineado a 4 bytes', glb.length % 4 === 0 && glb.readUInt32LE(12) % 4 === 0);
    const { json, bin } = readGlb(glb);
    check('  un nodo por malla, con su nombre, posición y extras',
        json.nodes.length === 2 && json.nodes[0].name === 'pieza' && json.nodes[0].extras.cima === 2 && json.nodes[1].translation[1] === 5);
    const position = json.accessors[json.meshes[0].primitives[0].attributes.POSITION];
    check('  POSITION con sus límites', JSON.stringify(position.min) === '[0,0,-3]' && JSON.stringify(position.max) === '[1,2,0]');
    const color = json.accessors[json.meshes[0].primitives[0].attributes.COLOR_0];
    check('  COLOR_0 en bytes normalizados', color.componentType === 5121 && color.normalized === true && color.count === 4);
    const index = json.accessors[json.meshes[0].primitives[0].indices];
    check('  índices de 16 bits en una malla pequeña', index.componentType === 5123 && index.count === 6);
    const view = json.bufferViews[position.bufferView];
    const back = new Float32Array(bin.buffer.slice(bin.byteOffset + view.byteOffset, bin.byteOffset + view.byteOffset + view.byteLength));
    check('  los datos binarios se leen de vuelta', back.every((v, i) => v === positions[i]));
    check('  todas las vistas empiezan alineadas a 4', json.bufferViews.every((v) => v.byteOffset % 4 === 0));
    const [rock, needles] = json.materials;
    check('materiales blancos y mates, con nombre', rock.name === 'roca' && rock.pbrMetallicRoughness.baseColorFactor.join() === '1,1,1,1'
        && rock.pbrMetallicRoughness.metallicFactor === 0 && rock.alphaMode === undefined);
    check('  la transparencia por recorte y doble cara', needles.alphaMode === 'MASK' && needles.alphaCutoff === 0.5 && needles.doubleSided === true);
    const imageView = json.bufferViews[json.images[0].bufferView];
    check('  la textura PNG va dentro, intacta', json.images[0].mimeType === 'image/png'
        && bin.subarray(imageView.byteOffset, imageView.byteOffset + imageView.byteLength).equals(png)
        && json.textures[0].source === 0 && needles.pbrMetallicRoughness.baseColorTexture.index === 0);

    const many = new Float32Array(70000 * 3);
    const big = readGlb(writeGlb({ meshes: [{ name: 'grande', material: 'roca', indices: [0, 69999, 1], attributes: { POSITION: { array: many, type: 'VEC3' } } }], materials: [{ name: 'roca' }] }));
    check('índices de 32 bits con más de 65 535 vértices', big.json.accessors[big.json.meshes[0].primitives[0].indices].componentType === 5125);

    const fails = (description) => { try { writeGlb(description); return false; } catch { return true; } };
    const one = { POSITION: { array: positions.slice(0, 9), type: 'VEC3' } };
    check('rechaza un material que no está en la lista', fails({ meshes: [{ name: 'x', material: 'oro', indices: [0, 1, 2], attributes: one }], materials: [{ name: 'roca' }] }));
    check('  un índice fuera de los vértices', fails({ meshes: [{ name: 'x', material: 'roca', indices: [0, 1, 3], attributes: one }], materials: [{ name: 'roca' }] }));
    check('  un atributo sin un valor por vértice', fails({ meshes: [{ name: 'x', material: 'roca', indices: [0, 1, 2], attributes: { ...one, NORMAL: { array: new Float32Array(6), type: 'VEC3' } } }], materials: [{ name: 'roca' }] }));
}

finish();
