#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
echo "===== LIVE/.htaccess (first 45 lines) ====="
head -45 "$LIVE/.htaccess"
echo "===== origin test via localhost ====="
curl -s -o /tmp/o.txt -w 'origin status=%{http_code}\n' -H 'Host: darkquora.com' --max-time 15 http://127.0.0.1/ 2>&1
head -c 200 /tmp/o.txt 2>&1; echo
echo "===== backup that existed before ====="
head -20 "$LIVE/.htaccess.bak-yandex-verification" 2>&1
