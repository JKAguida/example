// Lo mínimo que comparten los tests del front: contar fallos, cargar un módulo del front de cero y callar sus
// console.log de depuración. Cada test monta su propio navegador de mentira.
import { pathToFileURL, fileURLToPath } from 'node:url';
import path from 'node:path';

/** Raíz del repositorio: tests/frontend/support/ está tres niveles por debajo. */
export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');

let failures = 0;
let checks = 0;

export function check(desc, ok, detail = '') {
    checks++;
    if (!ok) failures++;
    console.log(`${ok ? 'ok   ' : 'FALLA'} ${desc}${!ok && detail ? '  → ' + detail : ''}`);
}

let loads = 0;
/** Importa un archivo del front (ruta relativa a la raíz) como módulo nuevo: cada carga es una página nueva. */
export async function importFresh(relativePath) {
    const url = pathToFileURL(path.join(ROOT, relativePath)).href + '?carga=' + (++loads);
    return quiet(() => import(url));
}

/** Ejecuta fn sin dejar salir los console.log del código probado (api.js imprime cada respuesta). */
export async function quiet(fn) {
    const log = console.log;
    console.log = () => {};
    try { return await fn(); } finally { console.log = log; }
}

/** Resumen y código de salida: 1 si algo falló o si no se comprobó nada. */
export function finish() {
    console.log(failures === 0 ? `\n${checks} comprobaciones, todo bien` : `\n${failures} de ${checks} fallaron`);
    process.exit(failures === 0 && checks > 0 ? 0 : 1);
}
