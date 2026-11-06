#!/usr/bin/env bash
# Print table=count for every base table, sorted. No output file, just stdout.
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE"
get() { grep -E "^$1=" .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" | tr -d '\r'; }
DB_HOST="$(get DB_HOST)"; DB_PORT="$(get DB_PORT)"; DB_NAME="$(get DB_DATABASE)"
DB_USER="$(get DB_USERNAME)"; DB_PASS="$(get DB_PASSWORD)"; : "${DB_PORT:=3306}"
M() { mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" --password="$DB_PASS" -N -B "$@"; }
for t in $(M -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$DB_NAME' AND table_type='BASE TABLE' ORDER BY table_name"); do
    printf '%s=%s\n' "$t" "$(M "$DB_NAME" -e "SELECT COUNT(*) FROM \`$t\`")"
done
