#!/usr/bin/env bash
# Construit le paquet de déploiement IONOS : gestcom-ionos.zip
#   site/ = interface compilée (Next.js export statique) + .htaccess + api/ + install/
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="${1:-$HERE/../gestcom-ionos.zip}"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

echo "1/3 Compilation de l'interface..."
( cd "$HERE/frontend" && { [ -d node_modules ] || npm ci; } && npm run build )

echo "2/3 Assemblage..."
PKG="$WORK/gestcom-ionos"
mkdir -p "$PKG/site"
cp -a "$HERE/frontend/out/." "$PKG/site/"
cp "$HERE/htaccess-racine.txt" "$PKG/site/.htaccess"
cp -a "$HERE/api" "$PKG/site/api"
cp -a "$HERE/install" "$PKG/site/install"
cp "$HERE/README-INSTALLATION.md" "$HERE/CONFIG-BASE-DE-DONNEES.txt" "$PKG/"
find "$PKG" -name '.DS_Store' -delete

echo "3/3 Création du zip..."
rm -f "$OUT"
( cd "$WORK" && zip -qr -X "$OUT" gestcom-ionos )
echo "OK -> $OUT"
