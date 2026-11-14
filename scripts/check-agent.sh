#!/usr/bin/env bash
# Agente de verificações do ODSign (roda no HOST, disparado pelo systemd: odsign-checks.path).
# A revisão de módulo (Superadmin > Funcionalidades > Revisar módulo) roda no container do app, que não
# tem Node; para as verificações de frontend ela grava storage/app/review/checks/<id>.req com o NOME de
# uma verificação. Este script só executa os comandos fixos abaixo (nunca o conteúdo do arquivo) e
# devolve <id>.out (saída) e <id>.status (código de saída, escrito por último).
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIR="$ROOT/storage/app/review/checks"
mkdir -p "$DIR"
exec 9>"$DIR/.lock"
flock -n 9 || exit 0
cd "$ROOT" || exit 1

node_exec() { # comando no container vite (dev) ou num node:22-alpine temporário (sem o serviço vite)
    if [[ -n "$(docker compose ps -q --status running vite 2>/dev/null)" ]]; then
        timeout 600 docker compose exec -T vite sh -c "$1"
    else
        timeout 600 docker run --rm -v "$ROOT":/var/www/html -w /var/www/html node:22-alpine sh -c "$1"
    fi
}

shopt -s nullglob
while :; do
    reqs=("$DIR"/*.req)
    [[ ${#reqs[@]} -eq 0 ]] && break
    for req in "${reqs[@]}"; do
        id="$(basename "$req" .req)"
        if [[ ! "$id" =~ ^[0-9a-z]{26}$ ]]; then rm -f "$req"; continue; fi
        check="$(tr -d '[:space:]' < "$req")"
        mv -f "$req" "$DIR/$id.running"
        out="$DIR/$id.out"
        case "$check" in
            vue_tsc) node_exec "npx vue-tsc --noEmit" > "$out" 2>&1 ;;
            eslint) node_exec "npx eslint resources/js" > "$out" 2>&1 ;;
            build) node_exec "npx vite build --outDir /tmp/odsign-build-check --emptyOutDir" > "$out" 2>&1 ;;
            sanitize_evidence) node_exec "node scripts/sanitize-evidence.mjs --check" > "$out" 2>&1 ;;
            *) echo "Verificação não permitida: $check" > "$out"; false ;;
        esac
        code=$?
        echo "$code" > "$DIR/$id.status"
        rm -f "$DIR/$id.running"
    done
done
exit 0
