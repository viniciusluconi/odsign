# Funções comuns dos scripts da hospedagem compartilhada (docs/hostinger.md). Lido com `source` pelos outros scripts.

# Poucas threads para o Node e o rolldown do Vite: as threads contam no limite de processos da conta (120) e, com uma
# por CPU do servidor, o build aborta ("The global thread pool has not been initialized"). Ver App\Support\Hosting::nodeEnv.
export RAYON_NUM_THREADS="${RAYON_NUM_THREADS:-4}" TOKIO_WORKER_THREADS="${TOKIO_WORKER_THREADS:-2}" UV_THREADPOOL_SIZE="${UV_THREADPOOL_SIZE:-4}"

# Raiz do projeto (dois níveis acima deste arquivo, ou ODSIGN_ROOT).
ROOT="${ODSIGN_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"

env_get() { # env_get CHAVE: valor no .env do projeto, sem aspas; vazio quando não há
    local line
    line="$(grep -E "^$1=" "$ROOT/.env" 2>/dev/null | tail -n 1)" || true
    line="${line#*=}"
    line="${line%$'\r'}"
    if [[ "$line" == \"*\" || "$line" == \'*\' ]]; then line="${line:1:${#line}-2}"; fi
    printf '%s' "$line"
}

set_env() { # set_env CHAVE valor: troca a linha no .env (ou acrescenta), sem seguir links simbólicos
    local file="$ROOT/.env" tmp
    [[ -L "$file" ]] && { echo "Recusado: .env é um link simbólico." >&2; return 1; }
    tmp="$(mktemp "$ROOT/.env.XXXXXX")" || return 1
    if grep -q "^$1=" "$file" 2>/dev/null; then
        awk -v k="$1" -v v="$2" 'BEGIN { FS = OFS = "=" } $1 == k { print k "=" v; next } { print }' "$file" > "$tmp"
    else
        { cat "$file" 2>/dev/null; printf '%s=%s\n' "$1" "$2"; } > "$tmp"
    fi
    chmod 600 "$tmp" && mv -f -- "$tmp" "$file"
}

put_file() { # put_file <destino> <conteúdo>: arquivo novo posto no lugar (mv não segue o destino)
    local tmp
    tmp="$(mktemp "$(dirname "$1")/.tmp.XXXXXX")" || return 1
    printf '%s\n' "$2" > "$tmp" && chmod 644 "$tmp" && mv -f -- "$tmp" "$1"
}

plain_file() { [[ -f "$1" && ! -L "$1" ]]; }

# PHP de linha de comando: HOSTING_PHP_BIN do .env, o da versão do painel (/opt/alt/php83) ou o do PATH.
find_php() {
    local php
    php="$(env_get HOSTING_PHP_BIN)"
    if [[ -z "$php" ]]; then
        for php in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php "$(command -v php 2>/dev/null)"; do
            [[ -n "$php" && -x "$php" ]] && break
        done
    fi
    printf '%s' "$php"
}

# Composer: HOSTING_COMPOSER_BIN (um composer.phar, rodado com o PHP acima) ou o do PATH.
composer_cmd() {
    local composer
    composer="$(env_get HOSTING_COMPOSER_BIN)"
    [[ -z "$composer" ]] && composer="$(command -v composer 2>/dev/null || true)"
    [[ -z "$composer" ]] && return 1
    # um .phar ou um script PHP roda com o PHP da hospedagem (o "php" do PATH pode ser outra versão)
    if [[ "$composer" == *.phar ]] || head -c 200 "$composer" 2>/dev/null | grep -q 'php'; then
        printf '%s %s' "$PHP" "$composer"
    else
        printf '%s' "$composer"
    fi
}

# Trava por diretório (o flock pode faltar na hospedagem): mkdir é atômico. Trava com mais de N minutos é liberada.
take_lock() { # take_lock <nome> <minutos>
    local dir="$ROOT/storage/framework/$1.lock"
    if mkdir "$dir" 2>/dev/null; then LOCK_DIR="$dir"; return 0; fi
    if [[ -n "$(find "$dir" -maxdepth 0 -mmin +"$2" 2>/dev/null)" ]]; then
        rmdir "$dir" 2>/dev/null && mkdir "$dir" 2>/dev/null && { LOCK_DIR="$dir"; return 0; }
    fi
    return 1
}
release_lock() { [[ -n "${LOCK_DIR:-}" ]] && rmdir "$LOCK_DIR" 2>/dev/null; LOCK_DIR=; }
