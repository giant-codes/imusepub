#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
echo "===== diff backup(Nov3) vs current live root .htaccess ====="
diff "$LIVE/.htaccess.bak-yandex-verification" "$LIVE/.htaccess" && echo "IDENTICAL"
echo "===== does live contain the XAMPP-only strings? ====="
grep -n 'RewriteBase' "$LIVE/.htaccess" || echo "no RewriteBase"
grep -n 'DOCUMENT_ROOT' "$LIVE/.htaccess" || echo "no DOCUMENT_ROOT"
echo "===== live root index.php ====="
cat "$LIVE/index.php"
echo "===== recent mtimes ====="
ls -l --time-style=full-iso "$LIVE/.htaccess" "$LIVE/.htaccess.bak-yandex-verification" "$LIVE/index.php" "$LIVE/public/index.php" 2>&1
echo "===== .gitattributes in repo (for eol) ====="
cat "$LIVE/.gitattributes" 2>&1
