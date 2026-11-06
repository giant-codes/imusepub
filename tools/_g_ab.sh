#!/usr/bin/env bash
# A/B: same 40 URLs at several concurrency levels, persistent connections off vs on.
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
W=/tmp/ab; rm -rf "$W"; mkdir -p "$W"; cd "$W"

grep -ho 'https://darkquora\.com[^<]*' "$LIVE"/public/sitemap-*.xml | sort -u | grep '/answers/' | head -40 > urls.txt

hit() {
    p="${1#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    [ "$c" != "200" ] && echo "$c $p"
    true
}
export -f hit

run_set() {
    local label="$1"
    echo "### $label"
    for p in 1 2 3 5 8; do
        xargs -a urls.txt -P "$p" -d '\n' -I{} bash -c 'hit "$@"' _ {} > "bad.$p.txt" 2>&1
        n=$(wc -l < "bad.$p.txt")
        printf '   P=%-2s non200=%s/40\n' "$p" "$n"
    done
}

set_flag() {
    cd "$LIVE"
    if grep -q '^DB_PERSISTENT=' .env; then
        sed -i "s|^DB_PERSISTENT=.*|DB_PERSISTENT=$1|" .env
    else
        sed -i "s|^DB_SOCKET=.*|&\nDB_PERSISTENT=$1|" .env
    fi
    php artisan optimize:clear >/dev/null 2>&1
    php artisan config:cache >/dev/null 2>&1
    echo "   DB_PERSISTENT=$1 applied; effective=$(php artisan tinker --execute 'echo var_export(config("database.connections.mysql.options"), true);' 2>/dev/null | tr -d '\n' | cut -c1-80)"
}

set_flag false
run_set "persistent OFF"
set_flag true
run_set "persistent ON"
