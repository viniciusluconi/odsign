#!/usr/bin/env bash
# Grava no GitHub (repositório deste checkout) os secrets da assinatura do app Android que o workflow android.yml usa,
# lidos de android/signing/ e android/firebase.properties (fora do git). Rodado pelo dono, com o gh logado: os valores
# vão direto dos arquivos para o GitHub, sem aparecer na tela. Ver docs/modulos/app-android.md § 8.
# Uso: android/scripts/github-secrets.sh
set -euo pipefail
here="$(cd "$(dirname "$0")/.." && pwd)"
signing="$here/signing"
test -f "$signing/odsign-upload.jks" && test -f "$signing/keystore.properties" || { echo "Faltam android/signing/odsign-upload.jks e keystore.properties." >&2; exit 1; }
cd "$here/.."
base64 -w0 "$signing/odsign-upload.jks" | gh secret set ANDROID_KEYSTORE_BASE64 --env google-play
gh secret set ANDROID_KEYSTORE_PROPERTIES --env google-play < "$signing/keystore.properties"
if [ -f "$here/firebase.properties" ]; then
  gh secret set ANDROID_FIREBASE_PROPERTIES --env google-play < "$here/firebase.properties"
fi
echo "Secrets da assinatura gravados no ambiente google-play do GitHub."
