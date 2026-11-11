#!/usr/bin/env bash
# Instala o backup diário do banco (systemd timer) no servidor. Rode uma vez, como root: scripts/install-backup-agent.sh
# Pré-requisito: perfil "odsign-backup" no AWS CLI do root (usuário IAM que só grava no bucket odsign-backup-db).
# Roda todo dia às 06:00 UTC (03:00 de Brasília); se o servidor estava desligado no horário, roda ao ligar.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
chmod +x "$ROOT/scripts/backup-db.sh"

cat > /etc/systemd/system/odsign-backup-db.service <<UNIT
[Unit]
Description=OdSign - backup do banco de produção para o S3
After=docker.service
Requires=docker.service

[Service]
Type=oneshot
WorkingDirectory=$ROOT
Environment=HOME=/root
ExecStart=$ROOT/scripts/backup-db.sh
TimeoutStartSec=1800
UNIT

cat > /etc/systemd/system/odsign-backup-db.timer <<UNIT
[Unit]
Description=OdSign - backup diário do banco

[Timer]
OnCalendar=*-*-* 06:00:00 UTC
Persistent=true
RandomizedDelaySec=10min

[Install]
WantedBy=timers.target
UNIT

systemctl daemon-reload
systemctl enable --now odsign-backup-db.timer
echo "Backup agendado. Próxima execução: systemctl list-timers odsign-backup-db.timer | Rodar agora: systemctl start odsign-backup-db.service | Logs: journalctl -u odsign-backup-db.service"
