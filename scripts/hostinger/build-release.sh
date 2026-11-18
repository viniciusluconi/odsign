#!/usr/bin/env bash
# Monta o pacote da hospedagem compartilhada (docs/hostinger.md) a partir do commit atual: o código e o .git (o painel
# Superadmin › Sistema › Código-fonte e as revisões de IA trabalham sobre um repositório git, como na VPS), o vendor/
# (composer install com as dependências de desenvolvimento, como na VPS: a revisão de módulo roda os testes e o pint no
# servidor) e o public/build (npm ci + vite build). Sem node_modules nem .env. Roda aqui ou no GitHub Actions.
#
#   bash scripts/hostinger/build-release.sh [saída.tar.gz]   (padrão: dist/odsign-hostinger.tar.gz)
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OUT="${1:-$ROOT/dist/odsign-hostinger.tar.gz}"
mkdir -p "$(dirname "$OUT")"
OUT="$(cd "$(dirname "$OUT")" && pwd)/$(basename "$OUT")"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
cd "$ROOT"

if [[ "$(git rev-parse --is-shallow-repository)" == "true" ]]; then
    echo "Clone raso: buscando o histórico completo (o .git do pacote precisa dele)"
    git fetch --unshallow --quiet origin || git fetch --unshallow --quiet
fi
BRANCH="$(git symbolic-ref --quiet --short HEAD || true)"
ORIGIN="$(git remote get-url origin 2>/dev/null | sed -E 's#https://[^@/]+@#https://#; s#^http://local_proxy@[^/]+/git/#https://github.com/#')"
[[ -n "$(git status --porcelain --untracked-files=no)" ]] && echo "AVISO: alterações não commitadas ficam de fora do pacote."

echo "==> Código de $(git rev-parse --short HEAD)${BRANCH:+ ($BRANCH)}"
git clone --quiet --no-local "$ROOT" "$TMP/odsign"
cd "$TMP/odsign"
[[ -n "$BRANCH" ]] && git checkout --quiet "$BRANCH"
if [[ "$ORIGIN" == https://github.com/* ]]; then git remote set-url origin "$ORIGIN"; else git remote remove origin; fi
# só o branch do pacote, como num clone novo do GitHub
for b in $(git for-each-ref --format='%(refname:short)' refs/heads/); do [[ "$b" == "$BRANCH" ]] || git branch -D -q "$b"; done
git gc --quiet --prune=now || true

echo "==> vendor (composer install)"
composer install --no-interaction --no-progress --prefer-dist --optimize-autoloader --quiet
# Sem acesso aos zips do GitHub, o composer instala pelo git: clone completo, com histórico, testes e ferramentas (vários
# GB). Cada pacote assim vira o mesmo conteúdo do zip oficial: git archive do commit instalado, que respeita o
# export-ignore do .gitattributes do pacote, sem o .git. Com os zips (GitHub Actions), não há o que fazer aqui.
converted=0
for git_dir in vendor/*/*/.git; do
    [[ -d "$git_dir" ]] || continue
    pkg="$(dirname "$git_dir")"
    rm -rf "$pkg.dist" && mkdir -p "$pkg.dist"
    git -C "$pkg" archive --format=tar HEAD | tar -x -C "$pkg.dist"
    rm -rf "$pkg" && mv "$pkg.dist" "$pkg"
    converted=$((converted + 1))
done
if [[ $converted -gt 0 ]]; then
    echo "    $converted pacote(s) instalados pelo git reduzidos ao conteúdo do zip"
    composer dump-autoload --optimize --quiet
fi
echo "==> public/build (npm ci + vite build)"
npm ci --no-audit --no-fund --loglevel=error
npm run build --silent
rm -rf node_modules bootstrap/cache/*.php storage/logs/*.log
cp "$ROOT/VERSION" VERSION

echo "==> $OUT"
tar -czf "$OUT" -C "$TMP" odsign
ls -lh "$OUT" | awk '{print $5, $9}'
