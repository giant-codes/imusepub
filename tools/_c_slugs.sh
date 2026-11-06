#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
mysql "${DSN[@]}" -N -B -e "SELECT slug FROM questions ORDER BY slug" > /tmp/prod_slugs.txt 2>/dev/null
echo "prod slugs: $(wc -l < /tmp/prod_slugs.txt)"
mysql "${DSN[@]}" -N -B -e "SELECT CONCAT(u.username,'|',p.country_code) FROM users u LEFT JOIN user_profile_details p ON p.user_id=u.id" > /tmp/prod_usernames.txt 2>/dev/null
echo "prod usernames: $(wc -l < /tmp/prod_usernames.txt)"
