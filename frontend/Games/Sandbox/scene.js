/**
 * La escena de prueba de Babylon.js: suelo, un cubo que gira y una esfera, con una cámara que orbita.
 * No sabe nada de la sesión ni de la API: recibe el lienzo y devuelve el motor, para que la página decida cuándo
 * arrancarla. Usa la global BABYLON que deja ../../lib/babylon/babylon.js.
 *
 * Los colores salen de las variables de app.css (es el único archivo que escribe colores).
 */
export function createScene(canvas) {
    const BABYLON = window.BABYLON;
    // Con antialias (el true) y adaptToDeviceRatio (el último): dibuja a la resolución real de la pantalla, nítido en el móvil.
    const engine = new BABYLON.Engine(canvas, true, {}, true);
    const scene = new BABYLON.Scene(engine);
    const palette = paletteOf(BABYLON);

    scene.clearColor = palette.niebla.toColor4(1);

    // Orbita alrededor del origen: alfa es el giro horizontal, beta la inclinación y el radio la distancia.
    const camera = new BABYLON.ArcRotateCamera('camera', -Math.PI / 4, Math.PI / 3, 9, BABYLON.Vector3.Zero(), scene);
    camera.lowerRadiusLimit = 4;
    camera.upperRadiusLimit = 20;
    camera.upperBetaLimit = Math.PI / 2.1; // que no pase por debajo del suelo
    camera.wheelDeltaPercentage = 0.01;
    camera.attachControl(canvas, true);

    const light = new BABYLON.HemisphericLight('light', new BABYLON.Vector3(0, 1, 0), scene);
    light.intensity = 0.9;

    const ground = BABYLON.MeshBuilder.CreateGround('ground', { width: 10, height: 10 }, scene);
    ground.material = material('ground-material', palette.lavanda, scene, BABYLON);

    const box = BABYLON.MeshBuilder.CreateBox('box', { size: 1.5 }, scene);
    box.position = new BABYLON.Vector3(-1.5, 0.75, 0);
    box.material = material('box-material', palette.violeta, scene, BABYLON);

    const sphere = BABYLON.MeshBuilder.CreateSphere('sphere', { diameter: 1.4, segments: 32 }, scene);
    sphere.position = new BABYLON.Vector3(1.5, 0.7, 0);
    sphere.material = material('sphere-material', palette.uva, scene, BABYLON);

    // El giro depende del tiempo entre fotogramas, no del número de fotogramas: va igual a 30 que a 120 fps.
    scene.onBeforeRenderObservable.add(() => {
        box.rotation.y += 0.001 * engine.getDeltaTime();
    });

    engine.runRenderLoop(() => scene.render());

    return engine;
}

function material(name, color, scene, BABYLON) {
    const result = new BABYLON.StandardMaterial(name, scene);
    result.diffuseColor = color;
    result.specularColor = new BABYLON.Color3(0.1, 0.1, 0.1); // casi sin brillo, a tono con el bento sin sombras
    return result;
}

function paletteOf(BABYLON) {
    const styles = window.getComputedStyle(window.document.documentElement);
    const color = (name) => BABYLON.Color3.FromHexString(styles.getPropertyValue(name).trim());
    return {
        niebla: color('--niebla'),
        lavanda: color('--lavanda'),
        violeta: color('--violeta'),
        uva: color('--uva'),
    };
}
