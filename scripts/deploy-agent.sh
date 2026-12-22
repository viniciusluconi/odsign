#!/usr/bin/env bash
# Agente de redeploy do ODSign (roda no HOST, como root, disparado pelo systemd: odsign-deploy.path).
# O painel Superadmin > Sistema grava storage/app/deploy/requests/<id>.version (+ <id>.changelog.md);
# este script troca a versão, recria TODOS os containers do compose e devolve status/log em
# storage/app/deploy/status/<id>.{status,log}. Em falha, volta à versão anterior.
#
# Variáveis: DEPLOY_DRY_RUN=1 (não executa docker), HEALTH_URL (padrão http://127.0.0.1:8000/up).
set -uo pipefail

# Instalado fora do checkout (/usr/local/lib/odsign, cópia do root): o caminho do projeto vem da unidade do systemd.
ROOT="${ODSIGN_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
LOCKS="${ODSIGN_LOCK_DIR:-/run/lock/odsign}"
DIR="$ROOT/storage/app/deploy"
REQ="$DIR/requests"
ST="$DIR/status"
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1:8000/up}"
DRY="${DEPLOY_DRY_RUN:-0}"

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

no_links "$ROOT/storage" "$ROOT/storage/app" "$DIR" "$REQ" "$REQ/done" "$ST"
mkdir -p "$REQ/done" "$ST"
no_links "$DIR" "$REQ" "$REQ/done" "$ST"
mkdir -p -m 700 "$LOCKS"
exec 9>"$LOCKS/deploy.lock"
flock -n 9 || exit 0
cd "$ROOT" || exit 1
# Arquivos do projeto lidos ou regravados aqui (VERSION, .env, CHANGELOG.md e os do compose): nunca links.
no_links VERSION .env CHANGELOG.md docker-compose.yml docker-compose.override.yml

# Sempre os arquivos do compose do projeto, nunca um COMPOSE_FILE vindo do .env (que o app consegue alterar).
compose() {
    local files=(-f docker-compose.yml)
    [[ -f docker-compose.override.yml ]] && files+=(-f docker-compose.override.yml)
    docker compose --project-directory "$ROOT" "${files[@]}" "$@"
}

step() { printf '\n[%s] ==> %s\n' "$(date '+%H:%M:%S')" "$*"; }
run() {
    printf '$ %s\n' "$*"
    if [[ "$DRY" == "1" ]]; then return 0; fi
    "$@"
}

set_env() { # set_env CHAVE valor (no .env, lido pelo Laravel e pela interpolação do docker compose)
    no_links .env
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
    put_file "$ROOT/VERSION" "$version"
    set_env APP_VERSION "$version"

    step "Atualizando imagens externas (postgres, gotenberg, caddy...)"
    run compose pull --ignore-buildable --ignore-pull-failures || true

    step "Construindo odsign-php:$version"
    run compose build --pull || return 1

    # O banco fica pronto antes de o código novo atender: as migrações são compatíveis com a versão que ainda está no ar.
    step "Migrações"
    run compose run --rm -T --no-deps app php artisan migrate --force || return 1

    step "Recriando todos os containers com a versão $version"
    run compose up -d --remove-orphans || return 1

    step "Aguardando o app responder"
    wait_healthy || return 1

    step "Cache e workers"
    run compose exec -T app php artisan optimize:clear || true
    run compose exec -T app php artisan queue:restart || true

    step "Containers"
    [[ "$DRY" == "1" ]] || compose ps --format 'table {{.Name}}\t{{.Image}}\t{{.Status}}' || true
    return 0
}

rollback() {
    step "Falhou — voltando para $PREV"
    # O código é o do repositório montado: para voltar também o código, troque o commit no servidor (docs/superadmin.md).
    echo "Commit do código em uso: $(git -C "$ROOT" rev-parse --short HEAD 2>/dev/null || echo desconhecido)"
    put_file "$ROOT/VERSION" "$PREV"
    set_env APP_VERSION "$PREV"
    run compose up -d --remove-orphans || true
    wait_healthy || true
}

prepend_changelog() { # prepend_changelog <arquivo-da-entrada>
    local entry="$1" tmp
    no_links CHANGELOG.md
    tmp="$(mktemp "$ROOT/.CHANGELOG.XXXXXX")"
    {
        printf '# Histórico de versões\n\n'
        cat "$entry"
        printf '\n'
        if [[ -f CHANGELOG.md ]]; then sed '1{/^# Histórico de versões$/d}' CHANGELOG.md | sed '1{/^$/d}'; fi
    } > "$tmp"
    chmod 644 "$tmp" && mv -f -- "$tmp" CHANGELOG.md
}

shopt -s nullglob
for req in "$REQ"/*.version; do
    id="$(basename "$req" .version)"
    entry="$REQ/$id.changelog.md"
    log="$ST/$id.log"
    status="$ST/$id.status"
    if [[ ! "$id" =~ ^[0-9]+$ ]] || ! plain_file "$req"; then mv -f -- "$req" "$REQ/done/"; continue; fi

    version="$(tr -d '[:space:]' < "$req")"
    open_log "$log" || continue
    put_file "$status" running
    PREV="$(tr -d '[:space:]' < VERSION 2>/dev/null)"; PREV="${PREV:-1.0.0}"

    if [[ ! "$version" =~ ^[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}$ ]]; then
        echo "Versão inválida." >&3
        put_file "$status" failed
    elif deploy "$version" >&3 2>&1; then
        plain_file "$entry" && prepend_changelog "$entry"
        step "Concluído: versão $version no ar" >&3
        put_file "$status" success
    else
        rollback >&3 2>&1
        put_file "$status" failed
    fi
    exec 3>&-
    mv -f -- "$req" "$REQ/done/"
    plain_file "$entry" && mv -f -- "$entry" "$REQ/done/"
done
exit 0
