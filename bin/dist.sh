#!/usr/bin/env bash
set -euo pipefail

SLUG="gopherpress"
VERSION=$(grep -m1 'Version:' gopherpress.php | sed 's/.*Version:[[:space:]]*//')
DIST_DIR="dist/${SLUG}"

echo "Building ${SLUG} v${VERSION}..."

rm -rf dist/
mkdir -p "${DIST_DIR}"

cp gopherpress.php "${DIST_DIR}/"
cp -r inc/        "${DIST_DIR}/inc/"
cp -r assets/     "${DIST_DIR}/assets/"
cp -r proxy/      "${DIST_DIR}/proxy/"

cd dist/
zip -r "${SLUG}-${VERSION}.zip" "${SLUG}/"
cd ..

rm -rf "${DIST_DIR}"

echo "Created dist/${SLUG}-${VERSION}.zip"
