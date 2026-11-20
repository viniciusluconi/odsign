#!/usr/bin/env bash
# Instala o backup diário do banco (systemd timer) no servidor. Rode uma vez, como root: scripts/install-backup-agent.sh
# Pré-requisito: perfil "odsign-backup" no AWS CLI do root (usuário IAM que só grava no bucket odsign-backup-db).
# Roda todo dia às 06:00 UTC (03:00 de Brasília); se o servidor estava desligado no horário, roda ao ligar.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# O systemd roda como root uma cópia fora do checkout (que os containers montam com escrita): mudar o script no
# repositório não muda o que o root executa até instalar de novo (rode este instalador depois de cada mudança).
LIB=/usr/local/lib/odsign
install -d -o root -g root -m 0755 "$LIB"
install -o root -g root -m 0700 "$ROOT/scripts/backup-db.sh" "$LIB/backup-db.sh"
install -o root -g root -m 0700 "$ROOT/scripts/backup-vps-s3.py" "$LIB/backup-vps-s3.py"

cat > /etc/systemd/system/odsign-backup-db.service <<UNIT
[Unit]
Description=ODSign - backup do banco de produção
After=docker.service
Requires=docker.service

[Service]
Type=oneshot
WorkingDirectory=$ROOT
Environment=HOME=/root
Environment=ODSIGN_ROOT=$ROOT
ExecStart=$LIB/backup-db.sh
TimeoutStartSec=1800
UNIT

cat > /etc/systemd/system/odsign-backup-db.timer <<UNIT
[Unit]
Description=ODSign - backup diário do banco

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
