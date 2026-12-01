#!/usr/bin/env bash
# Instala o wal-g (WAL contínuo do PostgreSQL no S3; docs/backup.md). Rode como root: scripts/install-wal-g.sh
# Pré-requisito: /etc/odsign/wal-g.env (0600) com a chave do usuário IAM odsign-wal, que grava, lê e lista só em
# s3://odsign-backup-db/wal-g/ e não apaga. Depois: docker compose up -d --no-deps postgres (liga o archive_mode).
set -euo pipefail
VERSION=v3.0.10
ASSET=wal-g-pg-24.04-amd64
SHA256=03ead332e08282be8e57dc10762fd2c418ba6a38262f6e3d096252ef45339fd5
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LIB=/usr/local/lib/odsign

[[ -f /etc/odsign/wal-g.env && ! -L /etc/odsign/wal-g.env ]] || { echo "Crie /etc/odsign/wal-g.env antes (docs/backup.md)." >&2; exit 1; }
chmod 600 /etc/odsign/wal-g.env

TMP="$(mktemp -d)"
trap 'rm -rf -- "$TMP"' EXIT
curl -fsSL -o "$TMP/wal-g.tar.gz" "https://github.com/wal-g/wal-g/releases/download/$VERSION/$ASSET.tar.gz"
echo "$SHA256  $TMP/wal-g.tar.gz" | sha256sum -c --quiet
tar -xzf "$TMP/wal-g.tar.gz" -C "$TMP" "$ASSET"
install -d -o root -g root -m 0755 "$LIB"
install -o root -g root -m 0755 "$TMP/$ASSET" "$LIB/wal-g"

# Backup base diário junto com o dump, no timer odsign-backup-db (scripts/install-backup-agent.sh).
install -d -m 0755 /etc/systemd/system/odsign-backup-db.service.d
printf '[Service]\nEnvironment=ODSIGN_WAL_BACKUP=1\n' > /etc/systemd/system/odsign-backup-db.service.d/wal.conf
systemctl daemon-reload
"$LIB/wal-g" --version
echo "Instalado. Ligue o arquivamento: cd $ROOT && docker compose up -d --no-deps postgres"
