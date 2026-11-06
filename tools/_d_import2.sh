#!/usr/bin/env bash
# Empty the production schema, then import the verified local dump into a
# genuinely empty database (mysqldump output assumes an empty target).
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE"

get() { grep -E "^$1=" .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" | tr -d '\r'; }
DB_HOST="$(get DB_HOST)"; DB_PORT="$(get DB_PORT)"; DB_NAME="$(get DB_DATABASE)"
DB_USER="$(get DB_USERNAME)"; DB_PASS="$(get DB_PASSWORD)"; : "${DB_PORT:=3306}"
M() { mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" --password="$DB_PASS" "$@"; }

echo "target: $DB_NAME @ $DB_HOST:$DB_PORT"
echo "--- pre-existing state ---"
M -N -B -e "SELECT CONCAT('tables_before=', COUNT(*)) FROM information_schema.tables WHERE table_schema='$DB_NAME';"
M -N -B "$DB_NAME" -e "SELECT CONCAT('discussion_import_files_before=', COUNT(*)) FROM discussion_import_files;" 2>&1
echo "--- existing unique key on discussion_import_files (if any) ---"
M -N -B "$DB_NAME" -e "SELECT CONCAT(index_name,' ',column_name) FROM information_schema.statistics WHERE table_schema='$DB_NAME' AND table_name='discussion_import_files' ORDER BY index_name, seq_in_index;" 2>&1

echo "--- dropping all tables ---"
M "$DB_NAME" -e "SET SESSION group_concat_max_len=1000000; SET FOREIGN_KEY_CHECKS=0; SELECT GROUP_CONCAT('\`', table_name, '\`') INTO @t FROM information_schema.tables WHERE table_schema='$DB_NAME'; SET @q = IFNULL(CONCAT('DROP TABLE IF EXISTS ', @t), 'SELECT 1'); PREPARE s FROM @q; EXECUTE s;"
echo "tables_after_drop=$(M -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME';")"

echo "--- import ---"
start=$(date +%s)
M --max-allowed-packet=1G --default-character-set=utf8mb4 "$DB_NAME" < /tmp/local2.sql
rc=$?
echo "import_rc=$rc duration=$(( $(date +%s) - start ))s"

echo "--- counts after import ---"
M -N -B "$DB_NAME" -e "
SELECT 'questions', COUNT(*) FROM questions
UNION ALL SELECT 'answers', COUNT(*) FROM answers
UNION ALL SELECT 'answer_comments', COUNT(*) FROM answer_comments
UNION ALL SELECT 'users', COUNT(*) FROM users;"
echo "tables_after_import=$(M -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME';")"
