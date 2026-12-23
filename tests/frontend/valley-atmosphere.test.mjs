// La atmósfera del valle: los fragmentos de shader que reemplazan la niebla de Babylon (frontend/Games/Valley/atmosphere.js)
// y los rayos de luz (godrays.js). Aquí se prueba el texto que se genera (que conserve lo de Babylon, que no pida uniforms nuevos y que lleve la
// paleta y el sol); cómo se ve, en el navegador. Se ejecuta con `composer test-frontend` o
// `node tests/frontend/valley-atmosphere.test.mjs`.
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { check, finish, importFresh, ROOT } from './support/harness.mjs';

const { ATMOSPHERE, atmosphereShaders } = await importFresh('frontend/Games/Valley/atmosphere.js');
const { FRAGMENT_SHADER, sunVisibility } = await importFresh('frontend/Games/Valley/godrays.js');

// La declaración de niebla de Babylon 9.40 (la copia de frontend/lib/), recortada a lo que importa.
const ORIGINAL = '#ifdef FOG\n#define FOGMODE_NONE 0.\nuniform vec4 vFogInfos;uniform vec3 vFogColor;varying vec3 vFogDistance;float CalcFogFactor()\n{return 1.0;}\n#endif\n';
const colors = { away: { r: 0.8, g: 0.6, b: 0.55 }, sun: { r: 1, g: 0.77, b: 0.53 } };
const { declaration, fragment } = atmosphereShaders({ original: ORIGINAL, sun: { x: -0.55, y: 0.1, z: 0.83 }, colors });

console.log('== declaración ==');
check('empieza con la de Babylon, sin tocarla (sus uniforms y CalcFogFactor)', declaration.startsWith(ORIGINAL));
check('  no declara uniforms nuevos (Babylon no los pasaría)', !/uniform/.test(declaration.slice(ORIGINAL.length)));
check('  todo lo nuevo va dentro de #ifdef FOG', /#ifdef FOG[\s\S]*valleyFogAmount[\s\S]*#endif\s*$/.test(declaration));
check('  define las funciones que usa el fragmento', ['valleyFogAmount', 'valleyCloudShadow', 'valleyFogColor']
    .every((name) => new RegExp(`(float|vec3) ${name}\\(`).test(declaration) && fragment.includes(`${name}(`)));
check('  lleva los colores de la paleta y el sol normalizado', declaration.includes('vec3(0.8, 0.6, 0.55)')
    && declaration.includes('vec3(1.0, 0.77, 0.53)') && /vec3\(-0\.54\d*, 0\.09\d*, 0\.82\d*\)/.test(declaration));
check('  los números de ATMOSPHERE, con punto decimal (GLSL no mezcla enteros y decimales)',
    declaration.includes(`${ATMOSPHERE.mistDensity}`) && declaration.includes(`${ATMOSPHERE.cloudHeight}.0`));
check('  la sombra de nube se estira como mucho como con el sol a ~17° (con el de verdad salían rayas)',
    (() => {
        const [, x, z] = declaration.match(/p\.xz \+ vec2\(([-\d.]+), ([-\d.]+)\)/) ?? [];
        return Math.hypot(Number(x), Number(z)) < 1 / 0.3 + 1e-9;
    })());

console.log('== fragmento ==');
check('dentro de #ifdef FOG', fragment.trim().startsWith('#ifdef FOG') && fragment.trim().endsWith('#endif'));
check('  usa solo lo que tienen los materiales del valle (vPositionW, vEyePosition, vFogColor, vFogInfos)',
    ['vPositionW', 'vEyePosition', 'vFogColor', 'vFogInfos.y'].every((name) => fragment.includes(name)));
check('  cambia color.rgb (lo que espera Babylon en ese punto del shader)', /color\.rgb\s*=/.test(fragment));
check('  la sombra de nube se pierde en la bruma', /valleyCloudShadow\([^;]*\* \(1\.0 - valleyFog\)/.test(fragment));

console.log('== rayos de luz ==');
{
    check('con el sol en pantalla, se ven del todo', sunVisibility({ x: 0.5, y: 0.6 }, true) === 1 && sunVisibility({ x: 0, y: 1 }, true) === 1);
    check('  con el sol detrás de la cámara, nada', sunVisibility({ x: 0.5, y: 0.5 }, false) === 0);
    check('  se apagan poco a poco al salir el sol de la pantalla', sunVisibility({ x: -0.1, y: 0.5 }, true) > 0
        && sunVisibility({ x: -0.1, y: 0.5 }, true) < 1 && sunVisibility({ x: 1.2, y: 0.5 }, true) < sunVisibility({ x: 1.1, y: 0.5 }, true));
    check('  y a un cuarto de pantalla fuera, nada', sunVisibility({ x: 0.5, y: 1.25 }, true) === 0 && sunVisibility({ x: -3, y: 0.5 }, true) === 0);
    const shader = FRAGMENT_SHADER(24);
    check('el shader da tantos pasos como pide la calidad', shader.includes('i < 24;') && shader.includes('/ 24.0'));
    // GLSL no compila 1 / 48.0: pasó en el navegador con reach = 1.0. Todo número fuera de la cabecera del bucle (enteros) tiene que llevar punto.
    const numbers = shader.replace(/for \(int i = 0; i < \d+; i\+\+\)/, '').match(/(?<![\w.])\d+(?:\.\d+)?(?![\w.])/g) ?? [];
    check('  todos sus números son decimales (GLSL no mezcla enteros y decimales)', numbers.every((n) => n.includes('.')),
        numbers.filter((n) => !n.includes('.')).join(', '));
}

console.log('== la copia de Babylon ==');
{
    // Si se actualiza frontend/lib/babylon/babylon.js, esto avisa de que los fragmentos que se reemplazan cambiaron.
    const babylon = readFileSync(path.join(ROOT, 'frontend/lib/babylon/babylon.js'), 'utf8');
    check('tiene el fragmento de niebla GLSL que se reemplaza', babylon.includes('"fogFragment"') && babylon.includes('color.rgb=mix(vFogColor,color.rgb,fog);'));
    check('  y su declaración, con los uniforms que el fragmento nuevo usa',
        babylon.includes('"fogFragmentDeclaration"') && babylon.includes('uniform vec4 vFogInfos;uniform vec3 vFogColor;varying vec3 vFogDistance;'));
}

finish();
