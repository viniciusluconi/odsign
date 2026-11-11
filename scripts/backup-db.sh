#!/usr/bin/env bash
# Backup do banco de produção (MySQL do docker compose) para o S3. Rodado pelo timer odsign-backup-db
# (scripts/install-backup-agent.sh); pode ser rodado à mão, como root: scripts/backup-db.sh
#
# Envia para s3://$BACKUP_BUCKET/:
#   mysql/odsign-<data>.sql.gz  dump completo (transação única, sem travar o app)
#   config/env-<data>           cópia do .env (o APP_KEY decifra as credenciais das integrações guardadas no banco)
# A retenção (35 dias) é feita pela regra de ciclo de vida do bucket, não por este script.
# Credenciais: perfil do AWS CLI $AWS_PROFILE, que só pode gravar nesse bucket (não lê nem apaga).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_BUCKET="${BACKUP_BUCKET:-odsign-backup-db}"
export AWS_PROFILE="${AWS_PROFILE:-odsign-backup}"
STATUS_DIR="$ROOT/storage/app/backup"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
TMP="$(mktemp -d /var/tmp/odsign-backup.XXXXXX)"
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$STATUS_DIR"

falhou() {
    echo "ERRO: $1" >&2
    printf '%s %s\n' "$(date -Iseconds)" "$1" > "$STATUS_DIR/last-error"
    exit 1
}

cd "$ROOT"
DUMP="$TMP/odsign-$STAMP.sql.gz"
# A senha vem do ambiente do container (MYSQL_PWD), nunca da linha de comando.
docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot \
    --single-transaction --quick --routines --triggers --events --hex-blob --no-tablespaces \
    --set-gtid-purged=OFF --default-character-set=utf8mb4 "$MYSQL_DATABASE"' | gzip -9 > "$DUMP" \
    || falhou "mysqldump falhou"

gzip -t "$DUMP" || falhou "arquivo do dump corrompido"
zcat "$DUMP" | tail -n 1 | grep -q "Dump completed" || falhou "dump incompleto (sem a linha final do mysqldump)"

aws s3 cp "$DUMP" "s3://$BACKUP_BUCKET/mysql/$(basename "$DUMP")" --only-show-errors --checksum-algorithm SHA256 \
    || falhou "envio do dump para o S3 falhou"
aws s3 cp "$ROOT/.env" "s3://$BACKUP_BUCKET/config/env-$STAMP" --only-show-errors --checksum-algorithm SHA256 \
    || falhou "envio do .env para o S3 falhou"

TAMANHO="$(stat -c %s "$DUMP")"
printf '%s s3://%s/mysql/%s %s bytes\n' "$(date -Iseconds)" "$BACKUP_BUCKET" "$(basename "$DUMP")" "$TAMANHO" > "$STATUS_DIR/last-success"
rm -f "$STATUS_DIR/last-error"
echo "Backup enviado: s3://$BACKUP_BUCKET/mysql/$(basename "$DUMP") ($TAMANHO bytes)"
