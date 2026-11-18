#!/usr/bin/env bash
# Instala o agente de configuração do host (systemd) no servidor. Rode uma vez, como root: scripts/install-host-agent.sh
# Permite alterar o nome do host e os servidores DNS pelo Superadmin > Configurações > Detalhes da VPS.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# O systemd roda como root uma cópia fora do checkout (que os containers montam com escrita): mudar o script no
# repositório não muda o que o root executa até instalar de novo (rode este instalador depois de cada mudança).
LIB=/usr/local/lib/odsign
install -d -o root -g root -m 0755 "$LIB"
install -o root -g root -m 0700 "$ROOT/scripts/host-agent.sh" "$LIB/host-agent.sh"
mkdir -p "$ROOT/storage/app/host/requests/done" "$ROOT/storage/app/host/status"

cat > /etc/systemd/system/odsign-host.service <<UNIT
[Unit]
Description=ODSign - nome do host / DNS solicitados pelo painel Superadmin

[Service]
Type=oneshot
WorkingDirectory=$ROOT
Environment=ODSIGN_ROOT=$ROOT
ExecStart=$LIB/host-agent.sh
TimeoutStartSec=300
UNIT

cat > /etc/systemd/system/odsign-host.path <<UNIT
[Unit]
Description=ODSign - observa pedidos de configuração do host

[Path]
PathExistsGlob=$ROOT/storage/app/host/requests/*.req
Unit=odsign-host.service

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable --now odsign-host.path
ODSIGN_ROOT="$ROOT" "$LIB/host-agent.sh" --state
date -Iseconds > "$ROOT/storage/app/host/agent-installed"
echo "Agente instalado. Status: systemctl status odsign-host.path | Logs: journalctl -u odsign-host.service"
