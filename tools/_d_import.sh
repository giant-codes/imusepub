#!/usr/bin/env bash
# Server-side import of the local dump. Creds come from the app's .env.
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE"

get() { grep -E "^$1=" .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" | tr -d '\r'; }

DB_HOST="$(get DB_HOST)"
DB_PORT="$(get DB_PORT)"
DB_NAME="$(get DB_DATABASE)"
DB_USER="$(get DB_USERNAME)"
DB_PASS="$(get DB_PASSWORD)"
: "${DB_PORT:=3306}"

echo "target: $DB_NAME @ $DB_HOST:$DB_PORT as $DB_USER"
echo "dump:   $(ls -l /tmp/local2.sql | awk '{print $5}') bytes"

start=$(date +%s)
mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" --password="$DB_PASS" \
      --max-allowed-packet=1G --default-character-set=utf8mb4 "$DB_NAME" < /tmp/local2.sql
rc=$?
end=$(date +%s)
echo "import_rc=$rc duration=$((end-start))s"

echo "--- counts after import ---"
mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" --password="$DB_PASS" -N -B "$DB_NAME" -e "
SELECT 'questions', COUNT(*) FROM questions
UNION ALL SELECT 'answers', COUNT(*) FROM answers
UNION ALL SELECT 'answer_comments', COUNT(*) FROM answer_comments
UNION ALL SELECT 'users', COUNT(*) FROM users;"
