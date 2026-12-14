---
description: Crea un worktree en .trees/<nombre> y ejecuta ahí el requerimiento, aislado de main
argument-hint: <requerimiento a ejecutar en el worktree>
allowed-tools: Bash(git worktree add:*), Bash(git worktree list:*), Bash(git branch --list:*), Bash(git status:*), Bash(composer install:*), Bash(cp:*), Bash(mkdir:*)
---

# /worktree

Requerimiento del usuario:

<requerimiento>
$ARGUMENTS
</requerimiento>

Invocar este comando es el permiso explícito del usuario para trabajar en un worktree (excepción a "se trabaja
en `main`, sin worktrees" de CLAUDE.md). Todo lo demás de CLAUDE.md sigue valiendo.

Si el requerimiento está vacío, pregunta qué hay que hacer y no crees nada.

## 1. Elegir el nombre

- Dedúcelo del requerimiento: kebab-case, en minúsculas, sin tildes ni `ñ`, de 2 a 5 palabras, con el contexto
  primero (`training-historial-completo`, `auth-limite-peticiones`, `front-modulo-navegador-falso`)
- Comprueba que no exista ni la carpeta `.trees/<nombre>` ni la rama `<nombre>` (`git worktree list`,
  `git branch --list <nombre>`). Si existe, añade un sufijo (`-2`) o elige otro nombre; nunca reutilices ni
  borres uno que ya existe

## 2. Avisar de lo que el worktree no tendrá

El worktree sale del último commit de `main`, no de la carpeta de trabajo. Ejecuta `git status --short` en la
raíz: si hay cambios sin commit, díselo al usuario en una línea (el worktree no los tendrá) y, si tocan lo que
pide el requerimiento, pregunta antes de seguir.

## 3. Crear y preparar el worktree

Desde la raíz del repositorio:

```bash
git worktree add .trees/<nombre>          # crea también la rama <nombre> desde HEAD
cp .env .trees/<nombre>/.env
mkdir -p .trees/<nombre>/src/Auth/Infrastructure/Security/keys
cp src/Auth/Infrastructure/Security/keys/*.pem .trees/<nombre>/src/Auth/Infrastructure/Security/keys/
cd .trees/<nombre> && composer install
```

- `.env`, las llaves `.pem` y `vendor/` están en `.gitignore`, así que el worktree nace sin ellos
- `vendor/` se instala en el worktree, **no se enlaza** al de `main`: el autoload apunta a la carpeta donde se
  instaló, y uno enlazado cargaría el `src/` de `main`
- Si algún paso falla, para y dilo; no sigas trabajando en un worktree a medio preparar

## 4. Trabajar aislado

- Todo se hace dentro de `/home/soporteti/projs/examplle/.trees/<nombre>/`: rutas absolutas con ese prefijo en
  Read/Edit/Write y `cd` a esa carpeta en Bash. **Ningún archivo fuera de ella se toca**, tampoco el CLAUDE.md
  de `main` (las notas para CLAUDE.md van en el CLAUDE.md del worktree)
- Sigue el modo de trabajo de CLAUDE.md: plan antes que código si el cambio no es trivial (y esperar a que el
  usuario lo apruebe), una decisión a la vez, tests primero, PHPStan y PHPUnit, y ejecutar el camino real
- Para no chocar con otra ejecución en `main` u otro worktree:
  - tests de integración con otra base: `DB_TEST_NAME=<DB_NAME>_test_<nombre_con_guiones_bajos> composer test`
  - servidores `php -S` en puertos que no sean 8000 ni 3000 (el front tiene `http://localhost:8000` fijo en
    `frontend/shared/api.js`: si hay que probar el front contra la API del worktree, dilo y acuerda cómo)
- Las migraciones nuevas no se aplican en la base de este equipo sin pedirlo

## 5. Al terminar

- **No hagas commit, ni fusión, ni push, ni borres el worktree** salvo que el usuario lo pida: los cambios
  quedan sin commit en `.trees/<nombre>`, en la rama `<nombre>`
- Resume qué cambió y por qué, qué se probó y qué no, y cómo revisarlo:
  - `git -C .trees/<nombre> status` y `git -C .trees/<nombre> diff`
  - para cerrarlo, cuando el usuario quiera: commit en la rama, `git merge <nombre>` desde `main`,
    `git worktree remove .trees/<nombre>` y `git branch -d <nombre>`
