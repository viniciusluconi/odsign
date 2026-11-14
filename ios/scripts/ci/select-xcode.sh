#!/usr/bin/env bash
# Seleciona o Xcode do build: XCODE_VERSION (ex.: 26.6) quando instalado; senão, o 26.x mais novo da imagem.
# A Apple exige o SDK do iOS 26 nos envios desde abril de 2026 (e o do iOS 27 a partir de abril de 2027).
set -euo pipefail

WANTED="${XCODE_VERSION:-}"
if [[ -n "$WANTED" && -d "/Applications/Xcode_${WANTED}.app" ]]; then
  APP="/Applications/Xcode_${WANTED}.app"
else
  APP="$(ls -d /Applications/Xcode_26*.app 2>/dev/null | sort -V | tail -1 || true)"
fi
if [[ -z "${APP:-}" ]]; then
  echo "Nenhum Xcode 26 nesta imagem do runner." >&2
  exit 1
fi
sudo xcode-select -s "$APP/Contents/Developer"
xcodebuild -version
