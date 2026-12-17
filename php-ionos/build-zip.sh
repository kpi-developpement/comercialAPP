#!/usr/bin/env bash
# Construit la livraison IONOS :
#   livraison-gestcom-php.zip
#     ├── gestcom-php.zip   le site complet (interface compilée + api/ + database/ + up.php + .htaccess)
#     ├── schema.sql        la base MySQL (identique à database/schema.sql)
#     └── guide.pdf         le guide d'installation
#
# Dossier du site dans l'URL : BASE_PATH=/ges ./build-zip.sh   (https://domaine/ges/)
#                              ./build-zip.sh                  (racine du domaine)
set -euo pipefail
BASE_PATH="${BASE_PATH:-}"
BASE_PATH="${BASE_PATH%/}"
case "$BASE_PATH" in ""|/*) ;; *) BASE_PATH="/$BASE_PATH" ;; esac
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="${1:-$HERE/../livraison-gestcom-php.zip}"
case "$OUT" in /*) ;; *) OUT="$PWD/$OUT" ;; esac
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

echo "1/4 Compilation de l'interface (dossier : ${BASE_PATH:-/})..."
( cd "$HERE/frontend" && { [ -d node_modules ] || npm ci; } && rm -rf .next out && NEXT_PUBLIC_BASE_PATH="$BASE_PATH" npm run build >/dev/null )

echo "2/4 Assemblage du site..."
SITE="$WORK/site"
mkdir -p "$SITE"
cp -a "$HERE/frontend/out/." "$SITE/"
sed "s#__BASE__#${BASE_PATH}#g" "$HERE/htaccess-racine.txt" > "$SITE/.htaccess"
cp "$HERE/up.php" "$HERE/README.md" "$SITE/"
cp -a "$HERE/api" "$SITE/api"
rm -f "$SITE/api/config.php" "$SITE/api/.gitignore"
sed -i "s#__BASE__#${BASE_PATH}#g" "$SITE/api/.htaccess"
cp -a "$HERE/database" "$SITE/database"
find "$SITE" -name '.DS_Store' -delete

echo "3/4 Guide PDF..."
LIV="$WORK/livraison"
mkdir -p "$LIV"
sed "s#__BASE__#${BASE_PATH}#g" "$HERE/guide/guide.html" > "$WORK/guide.html"
node "$HERE/guide/build-pdf.js" "$WORK/guide.html" "$LIV/guide.pdf"
cp "$HERE/database/schema.sql" "$LIV/schema.sql"

echo "4/4 Zips..."
( cd "$SITE" && zip -qr -X "$LIV/gestcom-php.zip" . )
rm -f "$OUT"
( cd "$LIV" && zip -q -X "$OUT" gestcom-php.zip schema.sql guide.pdf )
echo "OK -> $OUT"
