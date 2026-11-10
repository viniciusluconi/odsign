#!/usr/bin/env bash
# Instala o agente de verificações (systemd) usado pela revisão de módulo. Rode uma vez, como root:
# scripts/install-check-agent.sh
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
chmod +x "$ROOT/scripts/check-agent.sh"
mkdir -p "$ROOT/storage/app/review/checks"

cat > /etc/systemd/system/odsign-checks.service <<UNIT
[Unit]
Description=OdSign - verificações de frontend pedidas pela revisão de módulo
After=docker.service
Requires=docker.service

[Service]
Type=oneshot
WorkingDirectory=$ROOT
ExecStart=$ROOT/scripts/check-agent.sh
TimeoutStartSec=3600
UNIT

cat > /etc/systemd/system/odsign-checks.path <<UNIT
[Unit]
Description=OdSign - observa pedidos de verificação da revisão de módulo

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
