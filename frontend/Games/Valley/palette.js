/**
 * Los colores del valle, leídos de las variables --valle-* de valley.css (los colores viven en CSS: ver la cabecera de
 * ese archivo). Devuelve Color3 de Babylon, con el nombre de la variable sin el prefijo y en camelCase:
 * --valle-pasto-sombra → palette.pastoSombra.
 */
const NAMES = [
    'pasto', 'pasto-luz', 'pasto-sombra', 'pasto-verde', 'lecho', 'roca', 'roca-oscura', 'agua', 'cristal',
    'pino', 'pino-claro', 'tronco', 'flor', 'flor-clara', 'flor-centro', 'niebla', 'sol', 'cielo', 'suelo-luz',
    'cielo-horizonte', 'cielo-medio', 'cielo-alto', 'nube', 'nube-sombra', 'estrella',
    'cristal-hondo', 'cristal-oro', 'cristal-punta', 'mota-verde', 'mota-violeta',
];

export function valleyPalette(BABYLON) {
    const styles = window.getComputedStyle(window.document.documentElement);
    const palette = {};
    for (const name of NAMES) {
        const value = styles.getPropertyValue(`--valle-${name}`).trim();
        // Si falta la hoja de estilos, el valle se pinta en gris en vez de romperse: el fallo se ve sin abrir la consola.
        palette[camelCase(name)] = /^#[0-9a-f]{6}$/i.test(value)
            ? BABYLON.Color3.FromHexString(value)
            : new BABYLON.Color3(0.5, 0.5, 0.5);
    }
    return palette;
}

function camelCase(name) {
    return name.replace(/-([a-z])/g, (_, letter) => letter.toUpperCase());
}
