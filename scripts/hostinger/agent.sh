#!/usr/bin/env bash
# Agente da hospedagem compartilhada (HOSTING=shared, docs/hostinger.md): faz, como o próprio usuário da hospedagem, o
# papel do agente de redeploy da VPS (scripts/deploy-agent.sh, que lá roda como root pelo systemd). O agendador o chama
# a cada minuto (bootstrap/app.php); sem pedidos, sai em milissegundos.
#
# Troca de versão: o painel Superadmin › Sistema grava storage/app/deploy/requests/<id>.version (+ <id>.changelog.md);
# aqui a versão é trocada (VERSION e APP_VERSION), as dependências e o build do frontend são refeitos sobre o código
# que já está na pasta (o mesmo da VPS: o painel integra o GitHub antes, com Push GitHub), as migrações rodam e o cache
# é refeito; status/log voltam em storage/app/deploy/status/<id>.{status,log}. Em falha, volta à versão anterior.
#
# As verificações da revisão de módulo (vue-tsc, eslint, build) não passam por aqui: na hospedagem compartilhada o app
# as roda direto com o Node da pasta do usuário (App\Services\Review\CheckRunner). Nome do host e DNS são da Hostinger.
#
# Variáveis: DEPLOY_DRY_RUN=1 (só mostra os comandos), HEALTH_URL (padrão: APP_URL/up).
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
cd "$ROOT" || exit 1

DIR="$ROOT/storage/app/deploy"
REQ="$DIR/requests"
ST="$DIR/status"
DRY="${DEPLOY_DRY_RUN:-0}"
mkdir -p "$REQ/done" "$ST"
# Sinal para o painel de que o agente roda (o mesmo arquivo que o instalador da VPS grava), com a hora da última volta.
put_file "$DIR/agent-installed" "$(date -u +%Y-%m-%dT%H:%M:%SZ) hospedagem compartilhada (scripts/hostinger/agent.sh)"

shopt -s nullglob
reqs=("$REQ"/*.version)
[[ ${#reqs[@]} -eq 0 ]] && exit 0
take_lock deploy-agent 120 || exit 0
trap release_lock EXIT

PHP="$(find_php)"
if [[ -z "$PHP" ]]; then echo "PHP de linha de comando não encontrado (HOSTING_PHP_BIN)." >&2; exit 1; fi
NODE="$(env_get HOSTING_NODE_BIN)"
if [[ -n "$NODE" && -x "$NODE" ]]; then export PATH="$(dirname "$NODE"):$PATH"; else NODE=""; fi
APP_URL="$(env_get APP_URL)"
HEALTH_URL="${HEALTH_URL:-${APP_URL%/}/up}"

step() { printf '\n[%s] ==> %s\n' "$(date '+%H:%M:%S')" "$*"; }
run() {
    printf '$ %s\n' "$*"
    if [[ "$DRY" == "1" ]]; then return 0; fi
    "$@"
}

wait_healthy() {
    [[ "$DRY" == "1" ]] && { echo "(simulação) $HEALTH_URL"; return 0; }
    for _ in $(seq 1 30); do
        if curl -fsS -m 10 -o /dev/null "$HEALTH_URL"; then echo "OK: $HEALTH_URL"; return 0; fi
        sleep 2
    done
    echo "App não respondeu em $HEALTH_URL"
    return 1
}

frontend() { # build do frontend; npm ci só quando o package-lock.json mudou desde o último build
    local mark="$DIR/.package-lock.sha" sum
    sum="$(sha256sum package-lock.json | cut -d' ' -f1)"
    if [[ ! -d node_modules || "$(cat "$mark" 2>/dev/null)" != "$sum" ]]; then
        run npm ci --no-audit --no-fund || return 1
        [[ "$DRY" == "1" ]] || printf '%s\n' "$sum" > "$mark"
    fi
    run npm run build
}

deploy() { # deploy <versão>
    local version="$1" composer
    step "Versão $PREV -> $version"
    [[ "$DRY" == "1" ]] || { put_file "$ROOT/VERSION" "$version"; set_env APP_VERSION "$version"; }

    step "Dependências do PHP (composer install)"
    composer="$(composer_cmd)" || { echo "Composer não encontrado (HOSTING_COMPOSER_BIN)."; return 1; }
    # shellcheck disable=SC2086 # composer_cmd devolve "php composer.phar" quando é um phar
    run $composer install --no-interaction --no-progress --optimize-autoloader || return 1

    if [[ -n "$NODE" ]]; then
        step "Build do frontend (Node $(node -v 2>/dev/null))"
        frontend || return 1
    else
        step "Node.js não configurado (HOSTING_NODE_BIN): public/build fica como está"
    fi

    step "Migrações, cache e workers"
    run "$PHP" artisan migrate --force || return 1
    run "$PHP" artisan optimize:clear || true
    run "$PHP" artisan optimize || return 1
    run "$PHP" artisan queue:restart || true

    step "Aguardando o app responder"
    wait_healthy || return 1
    return 0
}

rollback() {
    step "Falhou — voltando para $PREV"
    [[ "$DRY" == "1" ]] || { put_file "$ROOT/VERSION" "$PREV"; set_env APP_VERSION "$PREV"; }
    run "$PHP" artisan optimize:clear || true
    run "$PHP" artisan optimize || true
    wait_healthy || true
}

prepend_changelog() { # prepend_changelog <arquivo-da-entrada>
    local entry="$1" tmp
    tmp="$(mktemp "$ROOT/.CHANGELOG.XXXXXX")"
    {
        printf '# Histórico de versões\n\n'
        cat "$entry"
        printf '\n'
        if [[ -f CHANGELOG.md ]]; then sed '1{/^# Histórico de versões$/d}' CHANGELOG.md | sed '1{/^$/d}'; fi
    } > "$tmp"
    chmod 644 "$tmp" && mv -f -- "$tmp" CHANGELOG.md
}

for req in "${reqs[@]}"; do
    id="$(basename "$req" .version)"
    entry="$REQ/$id.changelog.md"
    log="$ST/$id.log"
    status="$ST/$id.status"
    if [[ ! "$id" =~ ^[0-9]+$ ]] || ! plain_file "$req"; then mv -f -- "$req" "$REQ/done/"; continue; fi

    version="$(tr -d '[:space:]' < "$req")"
    put_file "$status" running
    PREV="$(tr -d '[:space:]' < VERSION 2>/dev/null)"; PREV="${PREV:-1.0.0}"
    {
        if [[ ! "$version" =~ ^[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}$ ]]; then
            echo "Versão inválida."
            false
        elif deploy "$version"; then
            plain_file "$entry" && [[ "$DRY" != "1" ]] && prepend_changelog "$entry"
            step "Concluído: versão $version no ar"
        else
            rollback
            false
        fi
    } > "$log" 2>&1
    if [[ $? -eq 0 ]]; then put_file "$status" success; else put_file "$status" failed; fi
    mv -f -- "$req" "$REQ/done/"
    plain_file "$entry" && mv -f -- "$entry" "$REQ/done/"
done
exit 0
