#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
echo "--- top level of LIVE ---"
ls -la "$LIVE" | head -30
echo "--- index.php present? ---"
ls -l "$LIVE/index.php" 2>&1
echo "--- public/ present? ---"
ls -ld "$LIVE/public" 2>&1
echo "--- public/index.php present? ---"
ls -l "$LIVE/public/index.php" 2>&1
echo "--- .htaccess ---"
ls -l "$LIVE/.htaccess" "$LIVE/public/.htaccess" 2>&1
echo "--- public dir listing (head) ---"
ls -la "$LIVE/public" 2>&1 | head -12
