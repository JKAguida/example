// Ejecuta todos los tests del front (tests/frontend/*.test.mjs), cada uno en su propio proceso de Node: cada
// archivo monta su navegador de mentira en globalThis y no debe ver el de otro.
// Uso: composer test-frontend   (o: node tests/frontend/run.mjs). Necesita Node 18 o más, sin paquetes de npm.
import { readdirSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const dir = path.dirname(fileURLToPath(import.meta.url));
const files = readdirSync(dir).filter(f => f.endsWith('.test.mjs')).sort();
const failed = [];

for (const file of files) {
    const result = spawnSync(process.execPath, [path.join(dir, file)], { encoding: 'utf8' });
    const ok = result.status === 0;
    if (!ok) failed.push(file);
    console.log(`${ok ? 'ok   ' : 'FALLA'} ${file}`);
    if (!ok) console.log((result.stdout + result.stderr).split('\n').map(l => '      ' + l).join('\n'));
}

console.log(failed.length === 0 ? `\n${files.length} archivos, todo bien` : `\n${failed.length} de ${files.length} archivos fallaron`);
process.exit(failed.length === 0 && files.length > 0 ? 0 : 1);
