#!/usr/bin/env bash
# Build dist/wbcom-demo-installer-<version>.zip with only the files the plugin needs at runtime.
set -euo pipefail
cd "$(dirname "$0")/.."
php bin/check-photos.php >&2
VERSION=$(sed -n 's/^ \* Version: *//p' wbcom-demo-installer.php | tr -d '\r')
STAGE=$(mktemp -d)/wbcom-demo-installer
mkdir -p "$STAGE" dist
rsync -a --exclude-from=.distignore ./ "$STAGE/"
# Every tracked file outside the dev-only top-level paths must ship (an unanchored pattern once dropped media/docs).
MISSING=$(git ls-files | grep -vE '^(libs/edd-sl-sdk/readme\.md|libs/package-signatures/README\.md|\.git|\.distignore|\.gate-check-allow|audit/|bin/|docs/|tests/|phpcs|phpstan|README\.md|CLAUDE\.md)' | while read -r f; do [ -e "$STAGE/$f" ] || echo "$f"; done)
[ -z "$MISSING" ] || { echo "Missing from build: $MISSING" >&2; exit 1; }
# Every entry deflated: the zip tool stores tiny files as plain text, and the store's upload firewall blocks plain PHP.
python3 -I - "$(dirname "$STAGE")" "dist/wbcom-demo-installer-$VERSION.zip" <<'PY'
import os, sys, zipfile
root, out = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for d, dirs, files in os.walk(os.path.join(root, "wbcom-demo-installer")):
        dirs.sort()
        for f in sorted(files):
            path = os.path.join(d, f)
            z.write(path, os.path.relpath(path, root))
PY
if LC_ALL=C grep -aq '<?php' "dist/wbcom-demo-installer-$VERSION.zip"; then echo "Plain PHP in the zip" >&2; exit 1; fi
echo "dist/wbcom-demo-installer-$VERSION.zip"
