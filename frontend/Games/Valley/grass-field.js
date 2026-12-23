/**
 * Las matas de pasto alrededor de la cámara. Una mata se modela una vez (briznas facetadas, del color de la sombra en la
 * base al de la luz en la punta) y se repite con instancias finas en las celdas cercanas (grass.js); cuando la cámara
 * cambia de celda se rehace la lista. El viento lo pone WindPlugin, que añade al shader del material un balanceo que crece
 * con la altura de cada vértice: la base queda quieta y la punta se mece.
 */
import { GRASS_CELL, cellOf, cellsAround, grassCell } from './grass.js';

/** Alto de una mata sin escalar, en metros: pasto de pradera, por debajo de la rodilla. */
const TUFT_HEIGHT = 0.55;
const BLADES = 7;

export function createGrassField(scene, camera, palette, { spireList, quality }, BABYLON) {
    const tuft = tuftMesh(scene, palette, BABYLON);
    const material = new BABYLON.StandardMaterial('grass-material', scene);
    material.diffuseColor = new BABYLON.Color3(1, 1, 1); // el color lo ponen los vértices y cada instancia
    material.specularColor = new BABYLON.Color3(0, 0, 0);
    material.backFaceCulling = false; // las briznas son planas: se ven por las dos caras
    const wind = createWindPlugin(material, BABYLON);
    tuft.material = material;
    tuft.receiveShadows = true;
    tuft.isPickable = false;

    const cache = new Map();
    const cellTufts = (cx, cz) => {
        const key = `${cx},${cz}`;
        if (!cache.has(key)) cache.set(key, grassCell(cx, cz, { perCell: quality.grassPerCell, spireList }));
        return cache.get(key);
    };

    let currentCell = null;
    const rebuild = (position) => {
        const radius = quality.grassRadius;
        const tufts = cellsAround(position.x, position.z, radius + GRASS_CELL).flatMap(([cx, cz]) => cellTufts(cx, cz));
        const matrices = new Float32Array(tufts.length * 16);
        const colors = new Float32Array(tufts.length * 4);
        const scaling = new BABYLON.Vector3();
        const translation = new BABYLON.Vector3();
        const matrix = new BABYLON.Matrix();
        tufts.forEach((t, i) => {
            // Las del borde, más pequeñas: el pasto se va acabando en vez de cortarse en un círculo.
            const fade = 1 - smooth(radius * 0.6, radius + GRASS_CELL, Math.hypot(t.x - position.x, t.z - position.z));
            const s = t.scale * fade;
            scaling.set(s, s, s);
            translation.set(t.x, t.y - 0.05, t.z);
            BABYLON.Matrix.ComposeToRef(scaling, BABYLON.Quaternion.RotationYawPitchRoll(t.rotation, 0, 0), translation, matrix);
            matrix.copyToArray(matrices, i * 16);
            colors.set([t.shade, t.shade, t.shade, 1], i * 4);
        });
        tuft.thinInstanceSetBuffer('matrix', matrices, 16, false);
        tuft.thinInstanceSetBuffer('color', colors, 4, false);
        tuft.thinInstanceRefreshBoundingInfo(false);
    };

    let time = 0;
    scene.onBeforeRenderObservable.add(() => {
        time += scene.getEngine().getDeltaTime() / 1000;
        wind.time = time;
        const position = camera.globalPosition;
        const cell = cellOf(position.x, position.z).join(',');
        if (cell !== currentCell) {
            currentCell = cell;
            rebuild(position);
        }
    });
    return tuft;
}

/** Una mata: BLADES briznas en abanico, cada una con base ancha, cintura y punta (tres triángulos). */
function tuftMesh(scene, palette, BABYLON) {
    const positions = [];
    const normals = [];
    const colors = [];
    const indices = [];
    const base = palette.pastoSombra, middle = palette.pasto, tip = palette.pastoLuz;
    for (let b = 0; b < BLADES; b++) {
        const angle = (b / BLADES) * Math.PI * 2 + b * 0.7;
        const lean = 0.12 + (b % 3) * 0.06; // cuánto se abre hacia fuera
        const height = TUFT_HEIGHT * (0.75 + ((b * 37) % 10) / 40);
        const width = 0.07;
        const dir = [Math.cos(angle), Math.sin(angle)];
        const side = [-dir[1], dir[0]];
        const point = (along, up, across) => [
            dir[0] * along + side[0] * across,
            up,
            dir[1] * along + side[1] * across,
        ];
        const start = positions.length / 3;
        const vertices = [
            [point(0, 0, -width), base],
            [point(0, 0, width), base],
            [point(lean * height * 0.4, height * 0.5, -width * 0.6), middle],
            [point(lean * height * 0.4, height * 0.5, width * 0.6), middle],
            [point(lean * height, height, 0), tip],
        ];
        for (const [p, c] of vertices) {
            positions.push(...p);
            // Normales hacia arriba: todas las briznas se iluminan como el suelo, sin caras negras al contraluz.
            normals.push(0, 1, 0);
            colors.push(c.r, c.g, c.b, 1);
        }
        indices.push(start, start + 1, start + 2, start + 1, start + 3, start + 2, start + 2, start + 3, start + 4);
    }
    const mesh = new BABYLON.Mesh('grass', scene);
    const data = new BABYLON.VertexData();
    data.positions = positions;
    data.normals = normals;
    data.colors = colors;
    data.indices = indices;
    data.applyToMesh(mesh);
    return mesh;
}

function smooth(edge0, edge1, x) {
    const t = Math.min(1, Math.max(0, (x - edge0) / (edge1 - edge0)));
    return t * t * (3 - 2 * t);
}

let WindPlugin = null;

/**
 * El viento: un plugin de material del núcleo de Babylon que inyecta unas líneas en el shader de vértices, después de
 * calcular la posición en el mundo. Mueve cada vértice en x y z según su altura dentro de la mata (la base no se mueve) y
 * una onda que recorre el valle, para que las matas vecinas se mezan casi a la vez y las lejanas no. La clase se define
 * la primera vez, con el BABYLON recibido, igual que el resto de módulos (ninguno lee la global al importarse).
 */
export function createWindPlugin(material, BABYLON) {
    WindPlugin ??= windPluginClass(BABYLON);
    return new WindPlugin(material);
}

function windPluginClass(BABYLON) {
    return class extends BABYLON.MaterialPluginBase {
        constructor(material) {
            super(material, 'ValleyWind', 200, { VALLEY_WIND: false });
            this.time = 0;
            this._enable(true);
        }

        getClassName() {
            return 'ValleyWindPlugin';
        }

        prepareDefines(defines) {
            defines.VALLEY_WIND = true;
        }

        getUniforms() {
            return {
                ubo: [{ name: 'windTime', size: 1, type: 'float' }],
                vertex: '#ifdef VALLEY_WIND\nuniform float windTime;\n#endif\n',
            };
        }

        bindForSubMesh(uniformBuffer) {
            uniformBuffer.updateFloat('windTime', this.time);
        }

        getCustomCode(shaderType) {
            if (shaderType !== 'vertex') return null;
            return {
                CUSTOM_VERTEX_UPDATE_WORLDPOS: `
#ifdef VALLEY_WIND
    float sway = positionUpdated.y * positionUpdated.y * 3.0;
    float phase = windTime * 1.6 + worldPos.x * 0.12 + worldPos.z * 0.09;
    worldPos.x += (sin(phase) * 0.7 + sin(phase * 2.3) * 0.3) * 0.12 * sway;
    worldPos.z += cos(phase * 0.8) * 0.06 * sway;
#endif
`,
            };
        }
    };
}
