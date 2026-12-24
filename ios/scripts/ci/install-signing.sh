#!/usr/bin/env bash
# Assinatura manual no runner macOS a partir dos secrets: IOS_DIST_CERT_P12_BASE64 (certificado com a chave),
# IOS_DIST_CERT_PASSWORD (senha do .p12) e IOS_APPSTORE_PROFILE_BASE64 (perfil App Store).
# Cria um keychain temporário, importa o certificado com a chave e instala o perfil. Exporta IOS_PROFILE_NAME,
# IOS_PROFILE_UUID e KEYCHAIN_PATH para os passos seguintes.
set -euo pipefail

WORK="${RUNNER_TEMP:-/tmp}/odsign-signing"
mkdir -p "$WORK"
chmod 700 "$WORK"
KEYCHAIN="$WORK/odsign.keychain-db"
KEYCHAIN_PASSWORD="$(openssl rand -hex 24)"
P12_PASSWORD="$(openssl rand -hex 24)"

echo "$IOS_DIST_CERT_P12_BASE64" | base64 --decode > "$WORK/original.p12"
echo "$IOS_APPSTORE_PROFILE_BASE64" | base64 --decode > "$WORK/app.mobileprovision"

# Refeito pelo LibreSSL do macOS (/usr/bin/openssl): um .p12 do OpenSSL 3 pode usar cifras que o Keychain não lê.
export IOS_DIST_CERT_PASSWORD
/usr/bin/openssl pkcs12 -in "$WORK/original.p12" -passin env:IOS_DIST_CERT_PASSWORD -nodes -out "$WORK/identity.pem"
/usr/bin/openssl pkcs12 -export -in "$WORK/identity.pem" -out "$WORK/distribution.p12" -passout "pass:$P12_PASSWORD"
rm -f "$WORK/original.p12" "$WORK/identity.pem"

security create-keychain -p "$KEYCHAIN_PASSWORD" "$KEYCHAIN"
security set-keychain-settings -lut 21600 "$KEYCHAIN"
security unlock-keychain -p "$KEYCHAIN_PASSWORD" "$KEYCHAIN"
security import "$WORK/distribution.p12" -P "$P12_PASSWORD" -A -t cert -f pkcs12 -k "$KEYCHAIN"
security set-key-partition-list -S apple-tool:,apple:,codesign: -s -k "$KEYCHAIN_PASSWORD" "$KEYCHAIN" >/dev/null
security list-keychains -d user -s "$KEYCHAIN" $(security list-keychains -d user | tr -d '"')
security find-identity -v -p codesigning "$KEYCHAIN"

security cms -D -i "$WORK/app.mobileprovision" > "$WORK/profile.plist"
UUID="$(/usr/libexec/PlistBuddy -c 'Print UUID' "$WORK/profile.plist")"
NAME="$(/usr/libexec/PlistBuddy -c 'Print Name' "$WORK/profile.plist")"
TEAM="$(/usr/libexec/PlistBuddy -c 'Print TeamIdentifier:0' "$WORK/profile.plist")"
for dir in "$HOME/Library/MobileDevice/Provisioning Profiles" "$HOME/Library/Developer/Xcode/UserData/Provisioning Profiles"; do
  mkdir -p "$dir"
  cp "$WORK/app.mobileprovision" "$dir/$UUID.mobileprovision"
done
rm -f "$WORK/distribution.p12"

{
  echo "IOS_PROFILE_NAME=$NAME"
  echo "IOS_PROFILE_UUID=$UUID"
  echo "KEYCHAIN_PATH=$KEYCHAIN"
  # Sempre: o XcodeGen, o archive e o ExportOptions dos passos seguintes leem o Team ID daqui.
  echo "IOS_TEAM_ID=${IOS_TEAM_ID:-$TEAM}"
} >> "${GITHUB_ENV:-/dev/null}"
echo "Perfil instalado: $NAME ($UUID), equipe $TEAM."
