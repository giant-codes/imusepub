#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
echo "--- prod questions 7140..7230 (id, slug) ---"
mysql "${DSN[@]}" -N -B -e "SELECT id, LEFT(slug,55) FROM questions WHERE id BETWEEN 7140 AND 7230 ORDER BY id" 2>&1
