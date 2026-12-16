#!/usr/bin/env bash
# Grava no GitHub os secrets da assinatura do app do iPhone a partir de um .p12 de um certificado Apple Distribution
# da equipe (por exemplo, o do CI do Orvya: o certificado vale para a equipe inteira) e do perfil "ODSign App Store"
# de ios/signing/ (gerado por `php ios/scripts/asc.php profile`, com os certificados ativos da equipe). Rodado pelo
# dono, com o gh logado: pede a senha do .p12 e não mostra nenhum valor. Ver docs/modulos/app-ios.md.
# Uso: ios/scripts/ci/secrets-from-p12.sh caminho/do/certificado.p12
set -euo pipefail
p12="${1:?Informe o caminho do .p12}"
here="$(cd "$(dirname "$0")/../.." && pwd)"
profile="$here/signing/ODSign_App_Store.mobileprovision"
test -f "$p12" || { echo "Não achei $p12." >&2; exit 1; }
test -f "$profile" || { echo "Falta $profile (php ios/scripts/asc.php profile)." >&2; exit 1; }
read -r -s -p "Senha do .p12: " pass; echo
work="$(mktemp -d)"; chmod 700 "$work"; trap 'rm -rf "$work"' EXIT
export P12_PASS="$pass"
extract() { openssl pkcs12 -in "$p12" -passin env:P12_PASS "$@" 2>/dev/null || openssl pkcs12 -legacy -in "$p12" -passin env:P12_PASS "$@"; }
extract -nokeys | openssl x509 -outform der -out "$work/distribution.cer"
extract -nocerts -nodes | openssl pkey -out "$work/distribution-key.pem"
serial="$(openssl x509 -inform der -in "$work/distribution.cer" -noout -serial | cut -d= -f2)"
echo "Certificado do .p12: serial $serial, $(openssl x509 -inform der -in "$work/distribution.cer" -noout -enddate)."
cd "$here/.."
base64 -w0 "$work/distribution.cer" | gh secret set IOS_DIST_CERT_BASE64
base64 -w0 "$work/distribution-key.pem" | gh secret set IOS_DIST_KEY_BASE64
base64 -w0 "$profile" | gh secret set IOS_PROFILE_BASE64
echo "Secrets IOS_DIST_CERT_BASE64, IOS_DIST_KEY_BASE64 e IOS_PROFILE_BASE64 gravados no GitHub."
