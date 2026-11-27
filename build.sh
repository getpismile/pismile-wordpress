#!/usr/bin/env bash
# Construit dist/pismile-login.zip, prêt à téléverser dans WordPress.
set -euo pipefail
cd "$(dirname "$0")"
SLUG=pismile-login
rm -rf dist && mkdir -p "dist/$SLUG"
# Copie tout sauf ce qui est listé dans .distignore.
tar --exclude-from=.distignore --exclude=./dist -cf - . | tar -xf - -C "dist/$SLUG"
(cd dist && zip -qr "$SLUG.zip" "$SLUG")
echo "dist/$SLUG.zip"
