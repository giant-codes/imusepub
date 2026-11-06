#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
OUT=/tmp/import_bookkeeping.sql
: > "$OUT"
for t in discussion_import_batches discussion_import_files discussion_import_batch_files; do
  echo "-- TABLE $t" >> "$OUT"
  mysqldump "${DSN[@]}" "$t" --no-create-info --complete-insert --skip-extended-insert --skip-comments --skip-lock-tables 2>>/tmp/ib.err >> "$OUT"
done
echo "bytes=$(wc -c < "$OUT")"
echo "stderr: $(cat /tmp/ib.err)"
