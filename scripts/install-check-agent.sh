#!/usr/bin/env bash
# Instala o agente de verificações (systemd) usado pela revisão de módulo. Rode uma vez, como root:
# scripts/install-check-agent.sh
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# O systemd roda como root uma cópia fora do checkout (que os containers montam com escrita): mudar o script no
# repositório não muda o que o root executa até instalar de novo (rode este instalador depois de cada mudança).
LIB=/usr/local/lib/odsign
install -d -o root -g root -m 0755 "$LIB"
install -o root -g root -m 0700 "$ROOT/scripts/check-agent.sh" "$LIB/check-agent.sh"
mkdir -p "$ROOT/storage/app/review/checks"

cat > /etc/systemd/system/odsign-checks.service <<UNIT
[Unit]
Description=ODSign - verificações de frontend pedidas pela revisão de módulo
After=docker.service
Requires=docker.service

[Service]
Type=oneshot
WorkingDirectory=$ROOT
Environment=ODSIGN_ROOT=$ROOT
ExecStart=$LIB/check-agent.sh
TimeoutStartSec=3600
UNIT

cat > /etc/systemd/system/odsign-checks.path <<UNIT
[Unit]
Description=ODSign - observa pedidos de verificação da revisão de módulo

[Path]
PathExistsGlob=$ROOT/storage/app/review/checks/*.req
Unit=odsign-checks.service

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable --now odsign-checks.path
date -Iseconds > "$ROOT/storage/app/review/checks-agent-installed"
echo "Agente instalado. Status: systemctl status odsign-checks.path | Logs: journalctl -u odsign-checks.service"
