#!/bin/sh
# Builds the installable ZIP from the plugin source. usage: build.sh SOURCE_DIR OUT_DIR
set -e
src=$(cd "$1" && pwd); out=$(cd "$2" && pwd); slug=dsd-works-avatar-manager
rm -f "$out/$slug.zip"; cd "$src/.."
zip -qrX "$out/$slug.zip" "$slug" -x '*/.*'
unzip -tq "$out/$slug.zip"
