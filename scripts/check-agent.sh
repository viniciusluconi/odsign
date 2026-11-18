#!/usr/bin/env bash
# Agente de verificações do ODSign (roda no HOST, disparado pelo systemd: odsign-checks.path).
# A revisão de módulo (Superadmin > Funcionalidades > Revisar módulo) roda no container do app, que não
# tem Node; para as verificações de frontend ela grava storage/app/review/checks/<id>.req com o NOME de
# uma verificação. Este script só executa os comandos fixos abaixo (nunca o conteúdo do arquivo) e
# devolve <id>.out (saída) e <id>.status (código de saída, escrito por último).
set -uo pipefail

# Instalado fora do checkout (/usr/local/lib/odsign, cópia do root): o caminho do projeto vem da unidade do systemd.
ROOT="${ODSIGN_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
LOCKS="${ODSIGN_LOCK_DIR:-/run/lock/odsign}"
DIR="$ROOT/storage/app/review/checks"
# storage/ é gravável pelos containers: um link simbólico deixado lá faria o root ler ou sobrescrever um arquivo do
# sistema. Os caminhos compartilhados nunca podem ser links, os arquivos de pedido são lidos só se forem arquivos
# comuns, e os de resposta são criados novos (mktemp + mv, que troca o nome sem seguir o destino).
no_links() { local p; for p in "$@"; do if [[ -L "$p" ]]; then echo "Recusado: $p é um link simbólico." >&2; exit 1; fi; done; }
plain_file() { [[ -f "$1" && ! -L "$1" ]]; }
put_file() { # put_file <destino> <conteúdo>
    local tmp; tmp="$(mktemp "$(dirname "$1")/.tmp.XXXXXX")" || return 1
    printf '%s\n' "$2" > "$tmp" && chmod 644 "$tmp" && mv -f -- "$tmp" "$1"
}
open_log() { # open_log <destino>: o descritor 3 passa a escrever num arquivo novo, já com o nome do log
    local tmp; tmp="$(mktemp "$(dirname "$1")/.log.XXXXXX")" || return 1
    exec 3>"$tmp" && chmod 644 "$tmp" && mv -f -- "$tmp" "$1"
}

no_links "$ROOT/storage" "$ROOT/storage/app" "$ROOT/storage/app/review" "$DIR"
mkdir -p "$DIR"
no_links "$DIR"
mkdir -p -m 700 "$LOCKS"
exec 9>"$LOCKS/checks.lock"
flock -n 9 || exit 0
cd "$ROOT" || exit 1

node_exec() { # comando no container vite (dev) ou num node:22-alpine temporário (sem o serviço vite)
    if [[ -n "$(docker compose --project-directory "$ROOT" -f docker-compose.yml ps -q --status running vite 2>/dev/null)" ]]; then
        timeout 600 docker compose --project-directory "$ROOT" -f docker-compose.yml exec -T vite sh -c "$1"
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
        if [[ ! "$id" =~ ^[0-9a-z]{26}$ ]] || ! plain_file "$req"; then rm -f -- "$req"; continue; fi
        check="$(tr -d '[:space:]' < "$req")"
        mv -f -- "$req" "$DIR/$id.running"
        open_log "$DIR/$id.out" || continue
        case "$check" in
            vue_tsc) node_exec "npx vue-tsc --noEmit" >&3 2>&1 ;;
            eslint) node_exec "npx eslint resources/js" >&3 2>&1 ;;
            build) node_exec "npx vite build --outDir /tmp/odsign-build-check --emptyOutDir" >&3 2>&1 ;;
            sanitize_evidence) node_exec "node scripts/sanitize-evidence.mjs --check" >&3 2>&1 ;;
            *) echo "Verificação não permitida." >&3; false ;;
        esac
        code=$?
        exec 3>&-
        put_file "$DIR/$id.status" "$code"
        rm -f "$DIR/$id.running"
    done
done
exit 0
