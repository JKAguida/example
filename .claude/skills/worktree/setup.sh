#!/usr/bin/env bash
# Crea .trees/<nombre> (rama <nombre> desde HEAD) y lo deja listo para trabajar:
# copia .env y las llaves .pem, que están en .gitignore, e instala vendor/ dentro.
#
# Uso: .claude/skills/worktree/setup.sh <nombre>
# Se puede llamar desde cualquier carpeta del repositorio, también desde otro worktree.
set -euo pipefail

if [ "$#" -ne 1 ]; then
    echo "Uso: $0 <nombre>" >&2
    exit 2
fi
name="$1"

# kebab-case en minúsculas, sin tildes: lo que acepta git como rama y se lee bien como carpeta.
# LC_ALL=C porque con un locale como es_MX el rango [a-z] también acepta "ó" o "ñ"
if ! printf '%s' "$name" | LC_ALL=C grep -Eqx '[a-z0-9]+(-[a-z0-9]+)*'; then
    echo "Nombre no válido: '$name'. Usa minúsculas, números y guiones (training-historial)." >&2
    exit 2
fi

# La raíz del repositorio principal, aunque se llame desde un worktree
root="$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")"
cd "$root"

path=".trees/$name"
if [ -e "$path" ]; then
    echo "Ya existe la carpeta $path. Elige otro nombre; no se toca la que hay." >&2
    exit 1
fi
if git show-ref --verify --quiet "refs/heads/$name"; then
    echo "Ya existe la rama $name. Elige otro nombre; no se toca la que hay." >&2
    exit 1
fi

git worktree add "$path"

if [ -f .env ]; then
    cp .env "$path/.env"
else
    echo "Aviso: no hay .env en la raíz; el worktree queda sin él." >&2
fi

keys="src/Auth/Infrastructure/Security/keys"
if compgen -G "$keys/*.pem" > /dev/null; then
    mkdir -p "$path/$keys"
    cp "$keys"/*.pem "$path/$keys/"
    chmod 600 "$path/$keys/private.pem" 2>/dev/null || true
else
    echo "Aviso: no hay llaves .pem en $keys; el worktree queda sin ellas." >&2
fi

# vendor/ se instala aquí, no se enlaza: el autoload apunta a la carpeta donde se instaló,
# y uno enlazado al de main cargaría el src/ de main
(cd "$path" && composer install --no-interaction --quiet)

echo "Listo: $root/$path (rama $name)"
