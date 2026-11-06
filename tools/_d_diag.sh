#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
echo "--- maintenance file present? ---"
ls -l storage/framework/maintenance.php 2>&1
echo "--- curl -D - / ---"
curl -s -D - -o /tmp/body.txt --max-time 20 https://darkquora.com/ 2>&1 | head -12
echo "--- first 400 bytes of body ---"
head -c 400 /tmp/body.txt 2>&1
echo
echo "--- artisan about (boots?) ---"
php artisan --version 2>&1 | head -2
echo "--- route:list root ---"
php artisan route:list --path=. 2>&1 | head -6
