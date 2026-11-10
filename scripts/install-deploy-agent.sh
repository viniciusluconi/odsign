#!/usr/bin/env bash
# Instala o agente de redeploy (systemd) no servidor. Rode uma vez, como root: scripts/install-deploy-agent.sh
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
chmod +x "$ROOT/scripts/deploy-agent.sh"
mkdir -p "$ROOT/storage/app/deploy/requests/done" "$ROOT/storage/app/deploy/status"

cat > /etc/systemd/system/odsign-deploy.service <<UNIT
[Unit]
Description=OdSign - redeploy solicitado pelo painel Superadmin
After=docker.service
Requires=docker.service

[Service]
Type=oneshot
WorkingDirectory=$ROOT
ExecStart=$ROOT/scripts/deploy-agent.sh
TimeoutStartSec=1800
UNIT

cat > /etc/systemd/system/odsign-deploy.path <<UNIT
[Unit]
Description=OdSign - observa pedidos de troca de versão

[Path]
PathExistsGlob=$ROOT/storage/app/deploy/requests/*.version
Unit=odsign-deploy.service

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable --now odsign-deploy.path
date -Iseconds > "$ROOT/storage/app/deploy/agent-installed"
echo "Agente instalado. Status: systemctl status odsign-deploy.path | Logs: journalctl -u odsign-deploy.service"
