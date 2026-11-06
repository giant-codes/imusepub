#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
mysql "${DSN[@]}" -N -B -e "SELECT id, answer_id, MD5(body), created_at FROM answer_comments WHERE id BETWEEN 4130000 AND 4140000 ORDER BY id LIMIT 120" 2>&1
