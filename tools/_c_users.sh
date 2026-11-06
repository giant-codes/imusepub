#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
mysql "${DSN[@]}" -N -B -e "SELECT id, username FROM users ORDER BY id" > /tmp/prod_ids_usernames.txt 2>/dev/null
echo "rows: $(wc -l < /tmp/prod_ids_usernames.txt)"
