/**
 * Las rocas generadas (assets/*.glb, de tools/valley-assets/) convertidas en mallas de Babylon: los datos por vértice
 * pasan a colores con la paleta (model-colors.js) y el detalle fino de roca se proyecta desde los tres ejes del mundo, sin
 * coordenadas de textura en el modelo. Como la proyección va en coordenadas del mundo, una aguja grande y una pequeña
 * tienen el grano del mismo tamaño.
 *
 * La proyección la hace un plugin propio sobre StandardMaterial (el material de siempre, con sus sombras, niebla,
 * instancias y postproceso). Se descartó el TriPlanarMaterial de la librería: en las agujas daba píxeles inválidos (NaN)
 * que el bloom convertía en rectángulos negros; su shader normaliza un vector que en algunas orientaciones vale cero.
 */
import { DETAIL_MEAN } from './detail-textures.js';
import { parseGlb } from './glb-reader.js';
import { rockColors } from './model-colors.js';
import { detailTexture } from './textures.js';

/** Descarga y lee un .glb del generador. Lanza si no llega (el valle no se puede armar sin sus rocas). */
export async function loadGlb(url) {
    const response = await fetch(url);
    if (!response.ok) throw new Error(`No se pudo descargar ${url} (${response.status})`);
    return parseGlb(await response.arrayBuffer());
}

/**
 * El material de roca: blanco (el color va en los vértices) con la textura de detalle de roca y su relieve proyectados en
 * los tres ejes. `tileSize`: metros que ocupa una repetición de la textura.
 */
export function rockMaterial(name, scene, BABYLON, { tileSize }) {
    const material = new BABYLON.StandardMaterial(name, scene);
    material.diffuseColor = new BABYLON.Color3(1, 1, 1);
    material.specularColor = new BABYLON.Color3(0, 0, 0); // la roca seca no brilla
    const { luminance, normal } = detailTexture('rock', scene, BABYLON, { uScale: 1, vScale: 1 });
    const Plugin = rockDetailPluginClass(BABYLON);
    material.rockDetail = new Plugin(material, { luminance, normal, tileSize, bump: 0.8 });
    return material;
}

let RockDetailPlugin = null;

/**
 * La clase del plugin, creada la primera vez que se pide: MaterialPluginBase es de la global BABYLON, que este módulo no
 * puede leer al importarse (el mismo caso que el viento del pasto).
 *
 * Detalle: la textura de roca se lee tres veces (planos zy, xz y xy del mundo) y se mezcla según hacia dónde mira cada
 * punto, con pesos afilados (potencia 4) para que la mezcla de dos proyecciones ocupe poco. Relieve: el mapa de normales
 * de cada proyección se suma a la normal de la superficie (la mezcla "UDN") antes de la iluminación.
 */
function rockDetailPluginClass(BABYLON) {
    if (RockDetailPlugin) return RockDetailPlugin;
    RockDetailPlugin = class extends BABYLON.MaterialPluginBase {
        constructor(material, { luminance, normal, tileSize, bump }) {
            super(material, 'ValleyRockDetail', 200, { VALLEY_ROCK: false });
            Object.assign(this, { luminance, normal, tileSize, bump });
            this._enable(true);
        }

        getClassName() {
            return 'ValleyRockDetailPlugin';
        }

        prepareDefines(defines) {
            defines.VALLEY_ROCK = true;
        }

        isReadyForSubMesh() {
            return this.luminance.isReady() && this.normal.isReady();
        }

        getSamplers(samplers) {
            samplers.push('rockDetailSampler', 'rockNormalSampler');
        }

        getActiveTextures(textures) {
            textures.push(this.luminance, this.normal);
        }

        getUniforms() {
            return {
                ubo: [{ name: 'rockTile', size: 1, type: 'float' }, { name: 'rockBump', size: 1, type: 'float' }],
                fragment: '#ifdef VALLEY_ROCK\nuniform float rockTile;\nuniform float rockBump;\n#endif\n',
            };
        }

        bindForSubMesh(uniformBuffer) {
            uniformBuffer.updateFloat('rockTile', this.tileSize);
            uniformBuffer.updateFloat('rockBump', this.bump);
            uniformBuffer.setTexture('rockDetailSampler', this.luminance);
            uniformBuffer.setTexture('rockNormalSampler', this.normal);
        }

        getCustomCode(shaderType) {
            if (shaderType !== 'fragment') return null;
            return {
                CUSTOM_FRAGMENT_DEFINITIONS: `
#ifdef VALLEY_ROCK
uniform sampler2D rockDetailSampler;
uniform sampler2D rockNormalSampler;
vec3 rockWeights(vec3 n) {
    vec3 w = pow(abs(n), vec3(4.0));
    return w / (w.x + w.y + w.z);
}
#endif
`,
                CUSTOM_FRAGMENT_UPDATE_DIFFUSE: `
#ifdef VALLEY_ROCK
    vec3 rockW = rockWeights(normalW);
    vec3 rockP = vPositionW / rockTile;
    float rockGray = texture2D(rockDetailSampler, rockP.zy).r * rockW.x
        + texture2D(rockDetailSampler, rockP.xz).r * rockW.y
        + texture2D(rockDetailSampler, rockP.xy).r * rockW.z;
    baseColor.rgb *= rockGray;
#endif
`,
                CUSTOM_FRAGMENT_BEFORE_LIGHTS: `
#ifdef VALLEY_ROCK
    vec2 rockNX = (texture2D(rockNormalSampler, rockP.zy).xy * 2.0 - 1.0) * rockBump;
    vec2 rockNY = (texture2D(rockNormalSampler, rockP.xz).xy * 2.0 - 1.0) * rockBump;
    vec2 rockNZ = (texture2D(rockNormalSampler, rockP.xy).xy * 2.0 - 1.0) * rockBump;
    normalW = normalize(
        vec3(normalW.x, rockNX.y + normalW.y, rockNX.x + normalW.z) * rockW.x
        + vec3(rockNY.x + normalW.x, normalW.y, rockNY.y + normalW.z) * rockW.y
        + vec3(rockNZ.x + normalW.x, rockNZ.y + normalW.y, normalW.z) * rockW.z);
#endif
`,
            };
        }
    };
    return RockDetailPlugin;
}

/** Una malla de roca a partir de una pieza leída del .glb, con los colores de la paleta. */
export function rockMesh(name, model, palette, material, scene, BABYLON) {
    // 1 / DETAIL_MEAN: la textura de detalle oscurece de media; los colores lo compensan.
    return modelMesh(name, model, rockColors(model.attributes.COLOR_0, palette, 1 / DETAIL_MEAN), material, scene, BABYLON);
}

/** Una malla de Babylon a partir de una pieza leída del .glb (con coordenadas de textura, si las trae) y sus colores. */
export function modelMesh(name, model, colors, material, scene, BABYLON) {
    const mesh = new BABYLON.Mesh(name, scene);
    const data = new BABYLON.VertexData();
    data.positions = model.attributes.POSITION;
    data.normals = model.attributes.NORMAL;
    if (model.attributes.TEXCOORD_0) data.uvs = model.attributes.TEXCOORD_0;
    // glTF dibuja por delante los triángulos en sentido antihorario; leídos tal cual, Babylon los ve por detrás (las
    // piedras salían como láminas huecas, comprobado en el navegador). Se invierte el orden de cada triángulo.
    const indices = model.indices.slice();
    for (let i = 0; i < indices.length; i += 3) [indices[i + 1], indices[i + 2]] = [indices[i + 2], indices[i + 1]];
    data.indices = indices;
    data.colors = colors;
    data.applyToMesh(mesh);
    mesh.material = material;
    return mesh;
}

/**
 * Pone una copia de la malla en cada sitio ({ x, y, z, scale, rotation }: escala uniforme, giro en el eje vertical) con
 * instancias finas, y devuelve la matriz de cada una (para colocar cosas encima, como el cristal de una aguja).
 */
export function placeRocks(mesh, placements, BABYLON) {
    const matrices = new Float32Array(placements.length * 16);
    const result = placements.map((p, index) => {
        const matrix = BABYLON.Matrix.Compose(
            new BABYLON.Vector3(p.scale, p.scale, p.scale),
            BABYLON.Quaternion.RotationYawPitchRoll(p.rotation, 0, 0),
            new BABYLON.Vector3(p.x, p.y, p.z),
        );
        matrix.copyToArray(matrices, index * 16);
        return matrix;
    });
    mesh.thinInstanceSetBuffer('matrix', matrices, 16, true);
    mesh.thinInstanceRefreshBoundingInfo(false);
    mesh.freezeWorldMatrix();
    return result;
}
