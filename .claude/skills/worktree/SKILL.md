---
name: worktree
description: Crea un worktree en .trees/<nombre> y ejecuta ahí el requerimiento, aislado de main
argument-hint: <requerimiento a ejecutar en el worktree>
disable-model-invocation: true
allowed-tools: Bash(.claude/skills/worktree/setup.sh:*), Bash(git worktree list:*), Bash(git branch --list:*), Bash(git status:*)
---

# /worktree

Requerimiento del usuario:

<requerimiento>
$ARGUMENTS
</requerimiento>

Invocar esta skill es el permiso explícito del usuario para trabajar en un worktree (excepción a "se trabaja
en `main`, sin worktrees" de CLAUDE.md). Por eso solo la invoca el usuario (`disable-model-invocation`).
Todo lo demás de CLAUDE.md sigue valiendo.

Si el requerimiento está vacío, pregunta qué hay que hacer y no crees nada.

## 1. Elegir el nombre

- Dedúcelo del requerimiento: kebab-case, en minúsculas, sin tildes ni `ñ`, de 2 a 5 palabras, con el contexto
  primero (`training-historial-completo`, `auth-limite-peticiones`, `front-modulo-navegador-falso`)
- Si ya existe la carpeta o la rama, `setup.sh` se niega y no toca nada: elige otro nombre (por ejemplo con
  `-2`). Nunca reutilices ni borres uno que ya existe

## 2. Avisar de lo que el worktree no tendrá

El worktree sale del último commit de `main`, no de la carpeta de trabajo. Ejecuta `git status --short` en la
raíz: si hay cambios sin commit, díselo al usuario en una línea (el worktree no los tendrá) y, si tocan lo que
pide el requerimiento, pregunta antes de seguir.

## 3. Crear y preparar el worktree

Desde la raíz del repositorio:

```bash
.claude/skills/worktree/setup.sh <nombre>
```

Hace `git worktree add .trees/<nombre>` (que crea la rama `<nombre>` desde HEAD), copia `.env` y las llaves
`.pem` (están en `.gitignore`, así que el worktree nace sin ellas) e instala `vendor/` dentro. Si falla o
avisa de que falta algo, para y díselo al usuario; no sigas en un worktree a medio preparar.

## 4. Trabajar aislado

- Todo se hace dentro de `/home/soporteti/projs/examplle/.trees/<nombre>/`: rutas absolutas con ese prefijo en
  Read/Edit/Write y `cd` a esa carpeta en Bash. **Ningún archivo fuera de ella se toca**, tampoco el CLAUDE.md ni
  `docs/` de `main` (las notas van en el CLAUDE.md o en `docs/` del worktree)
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
