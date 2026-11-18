#!/usr/bin/env bash
# Instalação e atualização do ODSign na hospedagem compartilhada da Hostinger (docs/hostinger.md). Roda no servidor,
# como o usuário da hospedagem (SSH do hPanel ou GitHub Actions, .github/workflows/hostinger.yml), a partir do pacote
# montado por scripts/hostinger/build-release.sh:
#
#   bash install.sh --package odsign-hostinger.tar.gz [--env env-inicial] [--domain odsign.io] [--app-dir ~/odsign]
#                   [--node] [--claude] [--libreoffice] [--docroot link|copy]
#
# Primeira instalação (a pasta do app não existe): extrai o pacote, põe o .env (o --env dado ou o modelo
# scripts/hostinger/env.example) e gera a APP_KEY. Atualização (a pasta existe): troca o código pelo do pacote e mantém
# .env, storage/ e node_modules (a pasta anterior fica em ~/odsign-backups/app-<data> para voltar). Nos dois casos:
# composer e qpdf na pasta do usuário (e, se pedidos, Node.js, Claude Code e LibreOffice), migrações e dados de base,
# cache, o public_html do domínio apontando para a pasta public do app (o conteúdo anterior vai para ~/odsign-backups) e,
# no fim, a linha do cron do agendador. Pode ser rodado de novo sem estragar nada.
set -euo pipefail

PACKAGE=""; ENV_FILE=""; DOMAIN="odsign.io"; APP_DIR="$HOME/odsign"; DOCROOT_MODE="link"
WITH_NODE=0; WITH_CLAUDE=0; WITH_LIBREOFFICE=0
LIBREOFFICE_URL="${LIBREOFFICE_URL:-https://appimages.libreitalia.org/LibreOffice-still.basic-x86_64.AppImage}"
while [[ $# -gt 0 ]]; do
    case "$1" in
        --package) PACKAGE="$2"; shift 2 ;;
        --env) ENV_FILE="$2"; shift 2 ;;
        --domain) DOMAIN="$2"; shift 2 ;;
        --app-dir) APP_DIR="$2"; shift 2 ;;
        --docroot) DOCROOT_MODE="$2"; shift 2 ;;
        --node) WITH_NODE=1; shift ;;
        --claude) WITH_CLAUDE=1; shift ;;
        --libreoffice) WITH_LIBREOFFICE=1; shift ;;
        *) echo "Opção desconhecida: $1" >&2; exit 2 ;;
    esac
done
[[ -n "$PACKAGE" && -f "$PACKAGE" ]] || { echo "Informe o pacote: --package odsign-hostinger.tar.gz" >&2; exit 2; }
PACKAGE="$(cd "$(dirname "$PACKAGE")" && pwd)/$(basename "$PACKAGE")"
[[ -z "$ENV_FILE" ]] || ENV_FILE="$(cd "$(dirname "$ENV_FILE")" && pwd)/$(basename "$ENV_FILE")"
[[ "$DOCROOT_MODE" == "link" || "$DOCROOT_MODE" == "copy" ]] || { echo "--docroot: link ou copy" >&2; exit 2; }

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BACKUPS="$HOME/odsign-backups"
LOCAL="$HOME/.local"
DOCROOT="$HOME/domains/$DOMAIN/public_html"
mkdir -p "$BACKUPS" "$LOCAL/bin" "$LOCAL/opt"
chmod 700 "$BACKUPS"
step() { printf '\n[%s] ==> %s\n' "$(date '+%H:%M:%S')" "$*"; }

# ---------------------------------------------------------------------------------------------------- PHP e extensões
step "PHP de linha de comando"
PHP=""
for candidate in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php "$(command -v php 2>/dev/null || true)"; do
    if [[ -n "$candidate" && -x "$candidate" ]] && "$candidate" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then
        PHP="$candidate"; break
    fi
done
[[ -n "$PHP" ]] || { echo "PHP 8.3 ou mais novo não encontrado. Escolha o PHP 8.3 no hPanel (Avançado › Configuração do PHP)." >&2; exit 1; }
"$PHP" -v | head -1
missing=""
for ext in pdo_mysql mbstring openssl curl gd intl zip bcmath fileinfo dom xml tokenizer ctype; do
    "$PHP" -m | grep -qix "$ext" || missing="$missing $ext"
done
if [[ -n "$missing" ]]; then
    echo "Extensões do PHP que faltam:$missing — ligue em hPanel › Avançado › Configuração do PHP › Extensões." >&2
    exit 1
fi
"$PHP" -m | grep -qix exif || echo "AVISO: sem a extensão exif, as fotos de perfil tiradas de lado não são giradas."
"$PHP" -r 'if (! function_exists("proc_open")) { fwrite(STDERR, "AVISO: proc_open desligado no PHP (disable_functions). Sem ele não rodam o agendador, as filas, o qpdf e o openssl das provas: tire-o do disable_functions em hPanel › Avançado › Configuração do PHP (docs/hostinger.md).\n"); }'

# ---------------------------------------------------------------------------------------------------- código
if [[ -d "$APP_DIR" ]]; then
    step "Atualização: código novo em $APP_DIR (mantém .env, storage/ e node_modules)"
    NEW="$APP_DIR.new-$STAMP"
    mkdir -p "$NEW"
    tar -xzf "$PACKAGE" -C "$NEW" --strip-components=1
    for keep in .env storage node_modules; do
        if [[ -e "$APP_DIR/$keep" ]]; then rm -rf "${NEW:?}/$keep"; mv "$APP_DIR/$keep" "$NEW/$keep"; fi
    done
    [[ -L "$APP_DIR/public/storage" ]] && { rm -f "$NEW/public/storage"; cp -P "$APP_DIR/public/storage" "$NEW/public/storage"; }
    mv "$APP_DIR" "$BACKUPS/app-$STAMP"
    mv "$NEW" "$APP_DIR"
    # só a última pasta anterior fica guardada (as outras ocupam espaço e inodes da hospedagem)
    { ls -1d "$BACKUPS"/app-* 2>/dev/null | sort | head -n -1 | xargs -r rm -rf; } || true
    FIRST=0
else
    step "Primeira instalação em $APP_DIR"
    mkdir -p "$APP_DIR"
    tar -xzf "$PACKAGE" -C "$APP_DIR" --strip-components=1
    FIRST=1
fi
cd "$APP_DIR"
export ODSIGN_ROOT="$APP_DIR"
source "$APP_DIR/scripts/hostinger/lib.sh"

if [[ ! -f .env ]]; then
    step ".env inicial"
    cp "${ENV_FILE:-scripts/hostinger/env.example}" .env
    chmod 600 .env
fi
set_env HOSTING shared
set_env HOSTING_PHP_BIN "$PHP"
[[ -n "$(env_get APP_URL)" ]] || set_env APP_URL "https://$DOMAIN"
[[ -n "$(env_get HOSTING_BACKUP_DIR)" ]] || set_env HOSTING_BACKUP_DIR "$BACKUPS"
for d in storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
    mkdir -p "$d"
done
chmod -R u+rwX storage bootstrap/cache

# ---------------------------------------------------------------------------------------------------- binários
unzip_to() { # unzip_to <zip> <destino>: unzip ou, sem ele, o ZipArchive do PHP
    mkdir -p "$2"
    if command -v unzip >/dev/null; then unzip -qo "$1" -d "$2"; else
        "$PHP" -r '$z = new ZipArchive; if ($z->open($argv[1]) !== true) { exit(1); } $z->extractTo($argv[2]); $z->close();' "$1" "$2"
    fi
}

step "Composer"
if [[ ! -s "$LOCAL/bin/composer.phar" ]]; then
    curl -fsSL -o "$LOCAL/bin/composer.phar" https://getcomposer.org/download/latest-stable/composer.phar
fi
set_env HOSTING_COMPOSER_BIN "$LOCAL/bin/composer.phar"
"$PHP" "$LOCAL/bin/composer.phar" --version

# qpdf dos pacotes do AlmaLinux da mesma versão do servidor (CloudLinux/AlmaLinux 8 ou 9): o binário oficial do qpdf
# pede glibc 2.34, mais nova que a das hospedagens em EL8. Extrai qpdf e qpdf-libs e põe um lançador com as bibliotecas.
qpdf_el() {
    local el base list dir rpm file pkg
    el="$(sed -n 's/^VERSION_ID="\{0,1\}\([0-9]*\).*/\1/p' /etc/os-release 2>/dev/null)"
    [[ "$el" == 8 || "$el" == 9 ]] || return 1
    command -v rpm2cpio >/dev/null && command -v cpio >/dev/null || return 1
    base="https://repo.almalinux.org/almalinux/$el/AppStream/x86_64/os/Packages/"
    list="$(curl -fsSL "$base")" || return 1
    dir="$LOCAL/opt/qpdf-el$el"
    rm -rf "$dir" && mkdir -p "$dir"
    for pkg in qpdf qpdf-libs; do
        file="$(grep -o "\"$pkg-[0-9][^\"]*\.el$el[^\"]*\.x86_64\.rpm\"" <<<"$list" | tr -d '"' | sort -V | tail -1)"
        [[ -n "$file" ]] || return 1
        rpm="$(mktemp "$LOCAL/opt/qpdf.XXXXXX.rpm")"
        curl -fsSL -o "$rpm" "$base$file" && (cd "$dir" && rpm2cpio "$rpm" | cpio -idm --quiet)
        rm -f "$rpm"
    done
    [[ -x "$dir/usr/bin/qpdf" ]] || return 1
    printf '#!/bin/sh\nLD_LIBRARY_PATH="%s/usr/lib64${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}" exec "%s/usr/bin/qpdf" "$@"\n' "$dir" "$dir" > "$LOCAL/bin/qpdf"
    chmod +x "$LOCAL/bin/qpdf"
    "$LOCAL/bin/qpdf" --version >/dev/null 2>&1 && printf '%s' "$LOCAL/bin/qpdf"
}

step "qpdf (normaliza os PDFs para o FPDI)"
QPDF="$(env_get QPDF_BINARY)"
if [[ -z "$QPDF" || ! -x "$QPDF" ]] || ! "$QPDF" --version >/dev/null 2>&1; then
    QPDF=""
    # versão mais nova pelo redirecionamento de /releases/latest (sem a API do GitHub, limitada por IP)
    tag="$(curl -fsSIL -o /dev/null -w '%{url_effective}' https://github.com/qpdf/qpdf/releases/latest | sed 's#.*/tag/##')" || true
    url=""
    [[ "$tag" =~ ^v[0-9.]+$ ]] && url="https://github.com/qpdf/qpdf/releases/download/$tag/qpdf-${tag#v}-bin-linux-x86_64.zip"
    if [[ -n "$url" ]]; then
        tmpzip="$(mktemp "$LOCAL/opt/qpdf.XXXXXX.zip")"
        curl -fsSL -o "$tmpzip" "$url"
        rm -rf "$LOCAL/opt/qpdf" && unzip_to "$tmpzip" "$LOCAL/opt/qpdf" && rm -f "$tmpzip"
        bin="$(find "$LOCAL/opt/qpdf" -type f -name qpdf -path '*/bin/*' | head -1)"
        if [[ -n "$bin" ]]; then
            chmod +x "$(dirname "$bin")"/* 2>/dev/null || true
            "$bin" --version >/dev/null 2>&1 && QPDF="$bin"
        fi
    fi
    [[ -n "$QPDF" ]] || QPDF="$(qpdf_el || true)"
    if [[ -n "$QPDF" ]]; then set_env QPDF_BINARY "$QPDF"; else set_env QPDF_BINARY ""; echo "AVISO: qpdf não instalado; PDFs com compressão moderna podem ser recusados."; fi
fi
[[ -n "$QPDF" ]] && "$QPDF" --version | head -1

if [[ $WITH_NODE -eq 1 ]]; then
    step "Node.js 22 (verificações da revisão de módulo e build na troca de versão)"
    NODE="$(env_get HOSTING_NODE_BIN)"
    if [[ -z "$NODE" || ! -x "$NODE" ]] || ! "$NODE" -v >/dev/null 2>&1; then
        file="$(curl -fsSL https://nodejs.org/dist/latest-v22.x/SHASUMS256.txt | grep -o 'node-v[0-9.]*-linux-x64\.tar\.gz' | head -1)"
        rm -rf "$LOCAL/opt/node" && mkdir -p "$LOCAL/opt/node"
        curl -fsSL "https://nodejs.org/dist/latest-v22.x/$file" | tar -xz -C "$LOCAL/opt/node" --strip-components=1
        NODE="$LOCAL/opt/node/bin/node"
        if "$NODE" -v >/dev/null 2>&1; then set_env HOSTING_NODE_BIN "$NODE"; else echo "AVISO: o Node.js 22 não roda neste servidor (glibc: $(ldd --version 2>&1 | head -1))."; NODE=""; fi
    fi
    [[ -n "$NODE" ]] && echo "Node $("$NODE" -v)"
fi

if [[ $WITH_CLAUDE -eq 1 ]]; then
    step "Claude Code (integração Anthropic pela assinatura e revisões de módulo)"
    if [[ ! -x "$LOCAL/bin/claude" ]]; then
        DISABLE_AUTOUPDATER=1 bash -c "$(curl -fsSL https://claude.ai/install.sh)" -- stable || echo "AVISO: o instalador do Claude Code falhou."
    fi
    if [[ -x "$LOCAL/bin/claude" ]] && "$LOCAL/bin/claude" --version >/dev/null 2>&1; then
        set_env CLAUDE_CODE_BIN "$(readlink -f "$LOCAL/bin/claude")"
        "$LOCAL/bin/claude" --version
    fi
fi

if [[ $WITH_LIBREOFFICE -eq 1 ]]; then
    step "LibreOffice (DOCX, ODT, RTF e TXT → PDF sem o Gotenberg)"
    SOFFICE="$(env_get LIBREOFFICE_BINARY)"
    if [[ -z "$SOFFICE" || ! -x "$SOFFICE" ]]; then
        app="$LOCAL/opt/libreoffice.AppImage"
        curl -fsSL -o "$app" "$LIBREOFFICE_URL" && chmod +x "$app"
        rm -rf "$LOCAL/opt/libreoffice" && mkdir -p "$LOCAL/opt/libreoffice"
        (cd "$LOCAL/opt/libreoffice" && "$app" --appimage-extract >/dev/null) && rm -f "$app"
        SOFFICE="$LOCAL/opt/libreoffice/squashfs-root/AppRun"
        if [[ -x "$SOFFICE" ]]; then set_env LIBREOFFICE_BINARY "$SOFFICE"; else echo "AVISO: LibreOffice não instalado."; fi
    fi
fi

# ---------------------------------------------------------------------------------------------------- Laravel
step "Banco, dados de base e cache"
[[ -n "$(env_get APP_KEY)" ]] || "$PHP" artisan key:generate --force
"$PHP" artisan migrate --force
"$PHP" artisan db:seed --force
# link do storage pelo bash (o symlink() do PHP vem desligado na Hostinger)
[[ -e public/storage ]] || ln -s "$APP_DIR/storage/app/public" "$APP_DIR/public/storage"
"$PHP" artisan optimize:clear >/dev/null
"$PHP" artisan optimize
"$PHP" artisan queue:restart || true

# ---------------------------------------------------------------------------------------------------- public_html
step "public_html de $DOMAIN → $APP_DIR/public ($DOCROOT_MODE)"
if [[ ! -d "$(dirname "$DOCROOT")" ]]; then
    echo "AVISO: $(dirname "$DOCROOT") não existe. Crie o site $DOMAIN no hPanel e rode de novo."
elif [[ "$DOCROOT_MODE" == "link" ]]; then
    if [[ -L "$DOCROOT" ]]; then
        [[ "$(readlink "$DOCROOT")" == "$APP_DIR/public" ]] || ln -sfn "$APP_DIR/public" "$DOCROOT"
    else
        [[ -e "$DOCROOT" ]] && mv "$DOCROOT" "$BACKUPS/public_html-$DOMAIN-$STAMP"
        ln -s "$APP_DIR/public" "$DOCROOT"
    fi
else
    # Sem links no docroot: index.php que carrega o app pela pasta dele, o .htaccess e links para cada item de public/.
    if [[ -L "$DOCROOT" ]]; then rm -f "$DOCROOT"; elif [[ -d "$DOCROOT" && ! -f "$DOCROOT/.odsign-docroot" ]]; then mv "$DOCROOT" "$BACKUPS/public_html-$DOMAIN-$STAMP"; fi
    mkdir -p "$DOCROOT"
    touch "$DOCROOT/.odsign-docroot"
    printf '<?php\n\nrequire %s;\n' "'$APP_DIR/public/index.php'" > "$DOCROOT/index.php"
    cp -f "$APP_DIR/public/.htaccess" "$DOCROOT/.htaccess"
    for item in "$APP_DIR"/public/* ; do
        name="$(basename "$item")"
        [[ "$name" == "index.php" ]] && continue
        ln -sfn "$item" "$DOCROOT/$name"
    done
fi
code="$(curl -sS -m 20 -o /dev/null -w '%{http_code}' "$(env_get APP_URL)/up" 2>/dev/null || true)"
echo "$(env_get APP_URL)/up → HTTP $code"

step "Pronto"
echo "Cron do agendador (hPanel › Avançado › Cron Jobs, a cada minuto):"
echo "  $PHP $APP_DIR/artisan schedule:run >> /dev/null 2>&1"
[[ $FIRST -eq 1 ]] && echo "Depois, abra $(env_get APP_URL)/instalar e crie a empresa e o Superadmin."
exit 0
