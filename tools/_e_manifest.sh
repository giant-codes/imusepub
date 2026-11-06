#!/usr/bin/env bash
# sha256 of every tracked app file, excluding .env, storage/ and vendor/.
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE"
while IFS= read -r p; do
    [ -z "$p" ] && continue
    if [ -f "$p" ]; then
        sha256sum "$p"
    else
        echo "MISSING  $p"
    fi
done < /tmp/manifest_paths.txt
echo "=== composer.lock ==="
sha256sum "$LIVE/composer.lock" 2>/dev/null || echo "no composer.lock"
