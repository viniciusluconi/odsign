#!/usr/bin/env bash
# Uso: ios/scripts/ci/simulator.sh "iPhone 17 Pro"
# Imprime o UDID do simulador disponível com esse nome no runtime iOS mais novo da máquina (os nomes mudam a cada
# imagem do GitHub: a macos-26 não tem "iPhone 16"). Liga o simulador e deixa a barra de status limpa para as capturas.
set -euo pipefail

NAME="${1:-iPhone 17 Pro}"
UDID="$(xcrun simctl list devices available -j | /usr/bin/python3 -c '
import json, sys
name = sys.argv[1]
best = None
for runtime, devices in json.load(sys.stdin)["devices"].items():
    if ".iOS-" not in runtime:
        continue
    version = tuple(int(part) for part in runtime.split(".iOS-")[-1].split("-") if part.isdigit())
    for device in devices:
        if device["name"] == name and device.get("isAvailable", True):
            if best is None or version > best[0]:
                best = (version, device["udid"])
if best is None:
    sys.exit("Simulador \"%s\" não encontrado nesta imagem." % name)
print(best[1])
' "$NAME")"

xcrun simctl boot "$UDID" >/dev/null 2>&1 || true
xcrun simctl bootstatus "$UDID" -b >/dev/null 2>&1 || true
xcrun simctl status_bar "$UDID" override --time "9:41" --dataNetwork wifi --wifiMode active --wifiBars 3 --cellularMode active --cellularBars 4 --batteryState charged --batteryLevel 100 >/dev/null 2>&1 || true
echo "$UDID"
