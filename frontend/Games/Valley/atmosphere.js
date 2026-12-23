/**
 * La atmósfera del valle sobre todo lo que se ve: bruma por capas y sombras de nubes. Reemplaza el fragmento de niebla que
 * Babylon mete en el shader de cada material (`fogFragment` y su declaración, en Effect.IncludesShadersStore), el único
 * punto que comparten todos, el terreno incluido (TerrainMaterial no acepta plugins). Decidido por el usuario el
 * 2026-12-23; precio y descartes en docs/decisiones/frontend.md ("Atmósfera del valle").
 *
 * - Bruma por capas: una neblina exponencial con la altura (espesa en el fondo del valle y sobre el río, fina en lo alto),
 *   calculada a lo largo de la línea de vista, sobre la bruma de distancia de siempre.
 * - Color según hacia dónde se mire: dorada y encendida hacia el sol, rosa violácea en la dirección contraria.
 * - Sombras de nubes: manchas que pasan con el viento sobre el suelo, estiradas por el sol bajo. Oscurecen el color final
 *   (no solo la luz del sol: es el precio del enfoque) y se pierden en la bruma.
 *
 * Todos esos materiales tienen vPositionW (el punto en el mundo) y vEyePosition (la cámara) antes de la niebla, comprobado
 * en el navegador con el código compilado de cada uno. Los colores y el sol van como constantes en el texto del shader:
 * Babylon no pasaría uniforms nuevos. El tiempo viaja en scene.fogStart (vFogInfos.y), que con niebla exponencial Babylon
 * solo usaba en la fórmula que aquí se reemplaza. Si se actualiza la copia de Babylon (frontend/lib/), comprobar que los
 * dos fragmentos siguen existiendo con estos nombres (createAtmosphere avisa en la consola si no).
 */

/** Los números de la bruma; las distancias, en metros. */
export const ATMOSPHERE = Object.freeze({
    hazeDensity: 0.0034, // la bruma de distancia (exponencial al cuadrado, como la de antes, algo más fina)
    mistDensity: 0.006, // la neblina a la altura del agua
    mistFalloff: 0.075, // cuánto adelgaza al subir: la mitad cada ~9 m
    cloudScale: 1 / 130, // tamaño de las manchas de nube (una por cada ~130 m)
    cloudHeight: 140, // a qué altura están las nubes que dan sombra
    cloudDrift: [0.9, 0.35], // metros por segundo
    cloudDarkness: 0.5, // cuánto deja del color una nube espesa
});

/** El texto GLSL de un número, siempre con punto decimal. */
const f = (n) => (Number.isInteger(n) ? `${n}.0` : `${n}`);
const vec3 = (c) => `vec3(${f(c.r)}, ${f(c.g)}, ${f(c.b)})`;

/**
 * Los dos fragmentos de shader. `original` es la declaración de Babylon tal cual (la conserva: Babylon convierte sus
 * uniforms en bloques y CalcFogFactor puede seguir usándose). Puro: se prueba en Node (tests/frontend/valley-atmosphere.test.mjs).
 */
export function atmosphereShaders({ original, sun, colors, settings = ATMOSPHERE }) {
    const length = Math.hypot(sun.x, sun.y, sun.z);
    const s = { x: sun.x / length, y: sun.y / length, z: sun.z / length };
    // Hacia dónde se desplaza en el suelo la sombra de algo que está a 1 m de altura. Con el sol de verdad (a 6° del
    // horizonte) serían 10 m por metro y en las laderas las manchas salían como rayas: para las nubes se calcula como si
    // el sol estuviera a unos 17°.
    const stretch = [s.x / Math.max(s.y, 0.3), s.z / Math.max(s.y, 0.3)];
    const declaration = `${original}
#ifdef FOG
// --- La atmósfera del valle (atmosphere.js) ---
float valleyHash(vec2 p) { return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }
float valleyNoise(vec2 p) {
    vec2 i = floor(p);
    vec2 u = fract(p);
    u = u * u * (3.0 - 2.0 * u);
    return mix(mix(valleyHash(i), valleyHash(i + vec2(1.0, 0.0)), u.x), mix(valleyHash(i + vec2(0.0, 1.0)), valleyHash(i + vec2(1.0, 1.0)), u.x), u.y);
}
// Cuánta nube tapa el sol para el punto p: se sigue el rayo hacia el sol hasta la capa de nubes y se mira allí.
float valleyCloudShadow(vec3 p, float time) {
    vec2 q = p.xz + vec2(${f(stretch[0])}, ${f(stretch[1])}) * (${f(settings.cloudHeight)} - p.y);
    q = (q - vec2(${f(settings.cloudDrift[0])}, ${f(settings.cloudDrift[1])}) * time) * ${f(settings.cloudScale)};
    float n = valleyNoise(q) * 0.55 + valleyNoise(q * 2.1 + 3.7) * 0.3 + valleyNoise(q * 4.3 + 9.1) * 0.15;
    return smoothstep(0.42, 0.62, n);
}
// Cuánta bruma hay entre la cámara y el punto (0 nada, 1 toda): la de distancia más la neblina que adelgaza al subir,
// integrada a lo largo de la línea de vista (fórmula cerrada de la niebla exponencial con la altura).
float valleyFogAmount(vec3 eye, vec3 p) {
    float dist = length(p - eye);
    float haze = dist * ${f(settings.hazeDensity)};
    float k = ${f(settings.mistFalloff)} * (p.y - eye.y);
    float along = abs(k) > 0.001 ? (1.0 - exp(-k)) / k : 1.0;
    float mist = ${f(settings.mistDensity)} * exp(-${f(settings.mistFalloff)} * max(eye.y, 0.0)) * dist * along;
    return 1.0 - exp(-(haze * haze + mist));
}
// El color de la bruma según hacia dónde se mira: el de la paleta de lado, rosa violáceo de espaldas al sol y dorado y
// encendido hacia él.
vec3 valleyFogColor(vec3 base, vec3 eye, vec3 p) {
    vec3 ray = normalize(p - eye);
    float toSun = dot(ray, vec3(${f(s.x)}, ${f(s.y)}, ${f(s.z)}));
    vec3 color = mix(${vec3(colors.away)}, base, smoothstep(-0.7, 0.2, toSun));
    return mix(color, ${vec3(colors.sun)}, pow(max(toSun, 0.0), 6.0) * 0.65);
}
#endif
`;
    const fragment = `#ifdef FOG
float valleyFog = valleyFogAmount(vEyePosition.xyz, vPositionW);
color.rgb *= mix(1.0, ${f(settings.cloudDarkness)}, valleyCloudShadow(vPositionW, vFogInfos.y) * (1.0 - valleyFog));
color.rgb = mix(color.rgb, valleyFogColor(vFogColor, vEyePosition.xyz, vPositionW), valleyFog);
#endif
`;
    return { declaration, fragment };
}

/**
 * Instala la atmósfera: reemplaza los fragmentos de niebla (antes de que compile ningún material, que Babylon hace al
 * primer dibujo) y deja la niebla de la escena encendida, que es lo que hace que los materiales incluyan el fragmento.
 */
export function createAtmosphere(scene, palette, sunDirection, BABYLON) {
    const store = BABYLON.Effect.IncludesShadersStore;
    if (!store.fogFragmentDeclaration || !store.fogFragment) {
        console.warn('Valle: esta versión de Babylon no tiene los fragmentos de niebla esperados; queda la niebla de siempre.');
    } else {
        const { declaration, fragment } = atmosphereShaders({
            original: store.fogFragmentDeclaration,
            sun: sunDirection,
            colors: { away: mixColor(palette.niebla, palette.nubeSombra, 0.55), sun: palette.sol },
        });
        store.fogFragmentDeclaration = declaration;
        store.fogFragment = fragment;
    }

    scene.fogMode = BABYLON.Scene.FOGMODE_EXP2;
    scene.fogDensity = ATMOSPHERE.hazeDensity; // ya no lo lee el shader; queda para quien mire la escena
    scene.fogColor = palette.niebla;
    scene.clearColor = palette.niebla.toColor4(1);

    let time = 0;
    scene.onBeforeRenderObservable.add(() => {
        time += scene.getEngine().getDeltaTime() / 1000;
        scene.fogStart = time;
    });
}

function mixColor(a, b, t) {
    return { r: a.r + (b.r - a.r) * t, g: a.g + (b.g - a.g) * t, b: a.b + (b.b - a.b) * t };
}
