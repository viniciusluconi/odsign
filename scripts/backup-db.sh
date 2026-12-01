#!/usr/bin/env bash
# Backup do banco de produção (PostgreSQL do docker compose) para o S3. Rodado pelo timer odsign-backup-db
# (scripts/install-backup-agent.sh); pode ser rodado à mão, como root: scripts/backup-db.sh
#
# Envia para s3://$BACKUP_BUCKET/:
#   postgresql/odsign-<data>.sql.gz  dump completo (transação única, sem travar o app)
#   config/env-<data>           cópia do .env (o APP_KEY decifra as credenciais das integrações guardadas no banco)
# A retenção (35 dias) é feita pela regra de ciclo de vida do bucket, não por este script.
# Credenciais: perfil do AWS CLI $AWS_PROFILE, que só pode gravar nesse bucket (não lê nem apaga).
set -euo pipefail
umask 077
# Instalado fora do checkout (/usr/local/lib/odsign, cópia do root): o caminho do projeto vem da unidade do systemd.
ROOT="${ODSIGN_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BACKUP_BUCKET="${BACKUP_BUCKET:-odsign-backup-db}"
STATUS_DIR="$ROOT/storage/app/backup"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
TMP="$(mktemp -d /var/tmp/odsign-backup.XXXXXX)"
archive=''
cleanup() {
    rm -rf -- "$TMP"
    [[ -z "$archive" ]] || rm -f -- "$archive"
}
trap cleanup EXIT
# storage/ é gravável pelos containers: nunca seguir um link simbólico deixado lá (o root sobrescreveria o destino).
for p in "$ROOT/storage" "$ROOT/storage/app" "$STATUS_DIR"; do [[ -L "$p" ]] && { echo "Recusado: $p é um link simbólico." >&2; exit 1; }; done
mkdir -p "$STATUS_DIR"
put_file() { # put_file <destino> <conteúdo>: arquivo novo posto no lugar (mv não segue o destino)
    local tmp; tmp="$(mktemp "$STATUS_DIR/.tmp.XXXXXX")" && printf '%s\n' "$2" > "$tmp" && chmod 644 "$tmp" && mv -f -- "$tmp" "$1"
}

falhou() {
    echo "ERRO: $1" >&2
    put_file "$STATUS_DIR/last-error" "$(date -Iseconds) $1"
    exit 1
}

cd "$ROOT"
# Sempre os arquivos do compose do projeto, nunca um COMPOSE_FILE vindo do .env (que o app consegue alterar).
compose() {
    local files=(-f docker-compose.yml)
    [[ -f docker-compose.override.yml ]] && files+=(-f docker-compose.override.yml)
    docker compose --project-directory "$ROOT" "${files[@]}" "$@"
}
DUMP="$TMP/odsign-$STAMP.sql.gz"
compose exec -T postgres sh -c 'exec pg_dump --no-owner --no-acl --username="$POSTGRES_USER" "$POSTGRES_DB"' | gzip -9 > "$DUMP" \
    || falhou "pg_dump falhou"

gzip -t "$DUMP" || falhou "arquivo do dump corrompido"

# Backup base do wal-g (ponto de partida da recuperação a qualquer momento com o WAL contínuo; docs/backup.md).
# A retenção é a do ciclo de vida do bucket: a credencial do wal-g não apaga.
if [[ "${ODSIGN_WAL_BACKUP:-0}" == 1 ]]; then
    compose exec -T -u postgres postgres sh -c 'exec wal-g backup-push "$PGDATA"' \
        || falhou "backup base do wal-g falhou"
    [[ -z "${ODSIGN_BACKUP_LOCAL_DIR:-}" ]] || touch "$ODSIGN_BACKUP_LOCAL_DIR/.last-wal-base-success"
fi

[[ -f "$ROOT/.env" && ! -L "$ROOT/.env" ]] || falhou ".env ausente ou link simbólico"
if [[ -n "${ODSIGN_BACKUP_LOCAL_DIR:-}" ]]; then
    install -d -m 0700 "$ODSIGN_BACKUP_LOCAL_DIR"
    archive="$(mktemp "$ODSIGN_BACKUP_LOCAL_DIR/.incomplete.XXXXXX")"
    tar -czf "$archive" -C "$TMP" "$(basename "$DUMP")" -C "$ROOT" .env storage/app || falhou "cópia local falhou"
    tar -tzf "$archive" >/dev/null || falhou "cópia local inválida"
    mv -- "$archive" "$ODSIGN_BACKUP_LOCAL_DIR/odsign-$STAMP.tar.gz"
    find "$ODSIGN_BACKUP_LOCAL_DIR" -maxdepth 1 -type f -name 'odsign-*.tar.gz' -mmin +20160 -delete
    if [[ "${ODSIGN_VPS_S3_BACKUP:-0}" == 1 ]]; then
        # Perfil que só grava no bucket (não lista, não lê, não apaga); a conta dona é conferida no envio.
        export AWS_PROFILE="${AWS_PROFILE:-odsign-backup}"
        owner="$(aws sts get-caller-identity --query Account --output text)" \
            || falhou "cópia local concluída, credencial do bucket de backup recusada"
        aws s3api put-object --bucket "$BACKUP_BUCKET" --key "postgresql/odsign-vps-$STAMP.tar.gz" \
            --body "$ODSIGN_BACKUP_LOCAL_DIR/odsign-$STAMP.tar.gz" --server-side-encryption AES256 \
            --checksum-algorithm SHA256 --expected-bucket-owner "$owner" >/dev/null \
            || falhou "cópia local concluída, envio ao bucket de backup falhou"
        touch "$ODSIGN_BACKUP_LOCAL_DIR/.last-remote-success"
    fi
    put_file "$STATUS_DIR/last-success" "$(date -Iseconds) $ODSIGN_BACKUP_LOCAL_DIR/odsign-$STAMP.tar.gz"
    rm -f "$STATUS_DIR/last-error"
    exit 0
fi

export AWS_PROFILE="${AWS_PROFILE:-odsign-backup}"
aws s3 cp "$DUMP" "s3://$BACKUP_BUCKET/postgresql/$(basename "$DUMP")" --only-show-errors --checksum-algorithm SHA256 \
    || falhou "envio do dump para o S3 falhou"
aws s3 cp "$ROOT/.env" "s3://$BACKUP_BUCKET/config/env-$STAMP" --only-show-errors --checksum-algorithm SHA256 \
    || falhou "envio do .env para o S3 falhou"

TAMANHO="$(stat -c %s "$DUMP")"
put_file "$STATUS_DIR/last-success" "$(date -Iseconds) s3://$BACKUP_BUCKET/postgresql/$(basename "$DUMP") $TAMANHO bytes"
rm -f "$STATUS_DIR/last-error"
echo "Backup enviado: s3://$BACKUP_BUCKET/postgresql/$(basename "$DUMP") ($TAMANHO bytes)"
