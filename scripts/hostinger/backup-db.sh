#!/usr/bin/env bash
# Backup diário do banco na hospedagem compartilhada (HOSTING=shared, docs/hostinger.md), pelo agendador às 06:00 UTC
# (bootstrap/app.php); pode ser rodado à mão: bash scripts/hostinger/backup-db.sh
#
# mysqldump em transação única (sem travar o app), conferido antes de guardar (gzip -t e a linha final do mysqldump), em
# HOSTING_BACKUP_DIR (padrão ~/odsign-backups, fora do public_html), com uma cópia do .env (a APP_KEY decifra as
# credenciais das integrações guardadas no banco) e retenção de HOSTING_BACKUP_DAYS dias (padrão 14). Os backups da
# própria Hostinger (hPanel › Backups) levam essa pasta junto. Situação em storage/app/backup/last-success e last-error.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
cd "$ROOT"

DEST="$(env_get HOSTING_BACKUP_DIR)"; DEST="${DEST:-$HOME/odsign-backups}"
DAYS="$(env_get HOSTING_BACKUP_DAYS)"; DAYS="${DAYS:-14}"
STATUS_DIR="$ROOT/storage/app/backup"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -p "$STATUS_DIR" "$DEST"
chmod 700 "$DEST"
TMP="$(mktemp -d "$DEST/.tmp.XXXXXX")"
trap 'rm -rf "$TMP"' EXIT

falhou() {
    echo "ERRO: $1" >&2
    put_file "$STATUS_DIR/last-error" "$(date -Iseconds) $1"
    exit 1
}

[[ "$(env_get DB_CONNECTION)" == "mysql" || "$(env_get DB_CONNECTION)" == "mariadb" ]] || falhou "DB_CONNECTION não é mysql"
DB="$(env_get DB_DATABASE)"
[[ -n "$DB" ]] || falhou "DB_DATABASE vazio"
command -v mysqldump >/dev/null || falhou "mysqldump não encontrado"

# Credenciais num arquivo de opções temporário (0600), nunca na linha de comando (visível no ps).
CNF="$TMP/my.cnf"
umask 077
{
    printf '[client]\n'
    printf 'user=%s\n' "$(env_get DB_USERNAME)"
    printf 'password="%s"\n' "$(env_get DB_PASSWORD | sed 's/\\/\\\\/g; s/"/\\"/g')"
    printf 'host=%s\n' "$(env_get DB_HOST)"
    if [[ -n "$(env_get DB_PORT)" ]]; then printf 'port=%s\n' "$(env_get DB_PORT)"; fi
} > "$CNF"

DUMP="$TMP/odsign-$STAMP.sql.gz"
mysqldump --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers --hex-blob --no-tablespaces \
    --default-character-set=utf8mb4 "$DB" | gzip -9 > "$DUMP" || falhou "mysqldump falhou"
gzip -t "$DUMP" || falhou "arquivo do dump corrompido"
zcat "$DUMP" | tail -n 1 | grep -q "Dump completed" || falhou "dump incompleto (sem a linha final do mysqldump)"

mv -f -- "$DUMP" "$DEST/"
plain_file "$ROOT/.env" || falhou ".env ausente ou link simbólico"
cp -- "$ROOT/.env" "$DEST/env-$STAMP" && chmod 600 "$DEST/env-$STAMP"
find "$DEST" -maxdepth 1 \( -name 'odsign-*.sql.gz' -o -name 'env-*' \) -mtime +"$DAYS" -delete

TAMANHO="$(stat -c %s "$DEST/$(basename "$DUMP")")"
put_file "$STATUS_DIR/last-success" "$(date -Iseconds) $DEST/$(basename "$DUMP") $TAMANHO bytes"
rm -f "$STATUS_DIR/last-error"
echo "Backup guardado: $DEST/$(basename "$DUMP") ($TAMANHO bytes)"
