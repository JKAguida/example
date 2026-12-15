# Decisiones de diseño

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

### Contenedor de DI
- Config dividida: `ContainerConfig` orquesta; `SharedContainerConfig` (6 bindings transversales) y
  `AuthContainerConfig`. `Shared` conoce que Auth existe, no sus 40 clases
- **Auto-wiring**: lo no registrado se resuelve por Reflection. Solo se registran decisiones reales
  (puerto → adaptador) y callables con configuración
- Resolución de parámetros — invariante: **exactamente un valor por parámetro** (`newInstanceArgs`
  es posicional). Cascada: tipo simple no nativo → resolver / valor por defecto / null si es nulable /
  excepción nombrando clase y parámetro
- `getName()` sobre `ReflectionNamedType`, no el cast: `__toString()` devuelve `"?Foo"` — sirve para
  mostrar, no para buscar
- `isInstantiable()` cubre interfaz, abstracta y constructor privado de una vez
- Detección de ciclos con `$inProgress[]` limpiado en un `finally`; la clave es `$targetClass` porque
  `$implementation` puede ser un Closure
- Instancias cacheadas por petición (PHP es shared-nothing: no hay estado entre peticiones). De eso
  dependen las transacciones: `TransactionManager` y los repositorios reciben la **misma** `\PDO`

