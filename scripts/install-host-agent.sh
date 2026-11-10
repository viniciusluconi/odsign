#!/usr/bin/env bash
# Instala o agente de configuração do host (systemd) no servidor. Rode uma vez, como root: scripts/install-host-agent.sh
# Permite alterar o nome do host e os servidores DNS pelo Superadmin > Configurações > Detalhes da VPS.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
chmod +x "$ROOT/scripts/host-agent.sh"
mkdir -p "$ROOT/storage/app/host/requests/done" "$ROOT/storage/app/host/status"

cat > /etc/systemd/system/odsign-host.service <<UNIT
[Unit]
Description=OdSign - nome do host / DNS solicitados pelo painel Superadmin

[Service]
Type=oneshot
WorkingDirectory=$ROOT
ExecStart=$ROOT/scripts/host-agent.sh
TimeoutStartSec=300
UNIT

cat > /etc/systemd/system/odsign-host.path <<UNIT
[Unit]
Description=OdSign - observa pedidos de configuração do host

[Path]
PathExistsGlob=$ROOT/storage/app/host/requests/*.req
Unit=odsign-host.service

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable --now odsign-host.path
"$ROOT/scripts/host-agent.sh" --state
date -Iseconds > "$ROOT/storage/app/host/agent-installed"
echo "Agente instalado. Status: systemctl status odsign-host.path | Logs: journalctl -u odsign-host.service"
