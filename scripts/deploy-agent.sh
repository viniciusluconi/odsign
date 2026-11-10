#!/usr/bin/env bash
# Agente de redeploy do OdSign (roda no HOST, como root, disparado pelo systemd: odsign-deploy.path).
# O painel Superadmin > Sistema grava storage/app/deploy/requests/<id>.version (+ <id>.changelog.md);
# este script troca a versão, recria TODOS os containers do compose e devolve status/log em
# storage/app/deploy/status/<id>.{status,log}. Em falha, volta à versão anterior.
#
# Variáveis: DEPLOY_DRY_RUN=1 (não executa docker), HEALTH_URL (padrão http://127.0.0.1:8000/up).
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIR="$ROOT/storage/app/deploy"
REQ="$DIR/requests"
ST="$DIR/status"
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1:8000/up}"
DRY="${DEPLOY_DRY_RUN:-0}"

mkdir -p "$REQ/done" "$ST"
exec 9>"$DIR/.lock"
flock -n 9 || exit 0
cd "$ROOT" || exit 1

step() { printf '\n[%s] ==> %s\n' "$(date '+%H:%M:%S')" "$*"; }
run() {
    printf '$ %s\n' "$*"
    if [[ "$DRY" == "1" ]]; then return 0; fi
    "$@"
}

set_env() { # set_env CHAVE valor (no .env, lido pelo Laravel e pela interpolação do docker compose)
    if grep -q "^$1=" .env 2>/dev/null; then
        sed -i "s|^$1=.*|$1=$2|" .env
    else
        printf '%s=%s\n' "$1" "$2" >> .env
    fi
}

wait_healthy() {
    [[ "$DRY" == "1" ]] && { echo "(simulação) $HEALTH_URL"; return 0; }
    for _ in $(seq 1 45); do
        if curl -fsS -o /dev/null "$HEALTH_URL"; then echo "OK: $HEALTH_URL"; return 0; fi
        sleep 2
    done
    echo "App não respondeu em $HEALTH_URL"
    return 1
}

deploy() { # deploy <versão>
    local version="$1"
    step "Versão $PREV -> $version"
    printf '%s\n' "$version" > VERSION
    set_env APP_VERSION "$version"

    step "Atualizando imagens externas (mailpit, gotenberg, s3, caddy, node...)"
    run docker compose pull --ignore-buildable --ignore-pull-failures || true

    step "Construindo odsign-php:$version"
    run docker compose build --pull || return 1

    step "Recriando todos os containers com a versão $version"
    run docker compose up -d --remove-orphans || return 1

    step "Aguardando o app responder"
    wait_healthy || return 1

    step "Migrações, cache e workers"
    run docker compose exec -T app php artisan migrate --force || return 1
    run docker compose exec -T app php artisan optimize:clear || true
    run docker compose exec -T app php artisan queue:restart || true

    step "Containers"
    [[ "$DRY" == "1" ]] || docker compose ps --format 'table {{.Name}}\t{{.Image}}\t{{.Status}}' || true
    return 0
}

rollback() {
    step "Falhou — voltando para $PREV"
    printf '%s\n' "$PREV" > VERSION
    set_env APP_VERSION "$PREV"
    run docker compose up -d --remove-orphans || true
    wait_healthy || true
}

prepend_changelog() { # prepend_changelog <arquivo-da-entrada>
    local entry="$1" tmp
    tmp="$(mktemp)"
    {
        printf '# Histórico de versões\n\n'
        cat "$entry"
        printf '\n'
        if [[ -f CHANGELOG.md ]]; then sed '1{/^# Histórico de versões$/d}' CHANGELOG.md | sed '1{/^$/d}'; fi
    } > "$tmp"
    mv "$tmp" CHANGELOG.md
}

shopt -s nullglob
for req in "$REQ"/*.version; do
    id="$(basename "$req" .version)"
    entry="$REQ/$id.changelog.md"
    log="$ST/$id.log"
    status="$ST/$id.status"
    if [[ ! "$id" =~ ^[0-9]+$ ]]; then mv -f "$req" "$REQ/done/"; continue; fi

    version="$(tr -d '[:space:]' < "$req")"
    : > "$log"
    echo running > "$status"
    PREV="$(tr -d '[:space:]' < VERSION 2>/dev/null)"; PREV="${PREV:-1.0.0}"

    if [[ ! "$version" =~ ^[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}$ ]]; then
        echo "Versão inválida: $version" >> "$log"
        echo failed > "$status"
    elif deploy "$version" >> "$log" 2>&1; then
        [[ -f "$entry" ]] && prepend_changelog "$entry"
        step "Concluído: versão $version no ar" >> "$log"
        echo success > "$status"
    else
        rollback >> "$log" 2>&1
        echo failed > "$status"
    fi
    mv -f "$req" "$REQ/done/"
    [[ -f "$entry" ]] && mv -f "$entry" "$REQ/done/"
done
exit 0
