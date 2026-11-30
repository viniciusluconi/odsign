#!/usr/bin/env bash
# Roda o Gradle do app Android num contêiner (JDK 21) com memória limitada, para não disputar a RAM com a produção na
# VPS. O SDK do Android e o cache do Gradle ficam fora do repositório (ANDROID_BUILD_HOME, padrão ~/.android-build), com
# a chave de depuração (android-user/debug.keystore), fixa para o SHA-1 do cliente Android do Google não mudar.
# Uso: android/scripts/docker-gradle.sh test assembleRelease
set -euo pipefail
here="$(cd "$(dirname "$0")/.." && pwd)"
repo="$(cd "$here/.." && pwd)"
cache="${ANDROID_BUILD_HOME:-$HOME/.android-build}"
mkdir -p "$cache/sdk" "$cache/gradle"
exec docker run --rm \
  --memory="${ANDROID_BUILD_MEMORY:-1600m}" --memory-swap="${ANDROID_BUILD_SWAP:-2400m}" --cpus="${ANDROID_BUILD_CPUS:-1.5}" \
  -e ANDROID_HOME=/opt/android-sdk -e GRADLE_USER_HOME=/gradle -e ANDROID_USER_HOME=/gradle/android-user -e TZ=America/Sao_Paulo \
  -v "$repo":/repo -v "$cache/sdk":/opt/android-sdk -v "$cache/gradle":/gradle \
  -w /repo/android eclipse-temurin:21-jdk ./gradlew --console=plain "$@"
