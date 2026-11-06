#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
Q() { mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e "$1" 2>&1; }
echo "--- telegram_posts.channel_id shape + channel rows ---"
Q "SELECT COLUMN_NAME, COLUMN_TYPE, IFNULL(REFERENCED_TABLE_NAME,'-') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='telegram_posts' AND COLUMN_NAME IN ('channel_id','telegram_message_id')"
Q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='telegram_channels'"
Q "SELECT id, COUNT(*) FROM telegram_posts GROUP BY id LIMIT 1"
echo "--- distinct channel ids used ---"
Q "SELECT IFNULL(GROUP_CONCAT(DISTINCT channel_id),'-') FROM telegram_posts"
echo "--- user_profile_details for 2471/2472 ---"
Q "SELECT COUNT(*) FROM user_profile_details WHERE user_id IN (2471,2472)"
echo "--- public_indexing / settings sanity (prod) ---"
Q "SELECT COUNT(*) FROM quesvi_admin_settings"
echo "=== EXPORT ==="
OUT=/tmp/b_export.sql
: > "$OUT"
dump() { # table, where, optional order note
  {
    echo "-- TABLE $1"
    mysqldump -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" "$1" \
      --no-create-info --complete-insert --skip-extended-insert --skip-comments \
      --where="$2" 2>/dev/null
  } >> "$OUT"
}
QW="id=7158 OR id BETWEEN 7185 AND 7202"
QA="question_id=7158 OR question_id BETWEEN 7185 AND 7202"
QAS="answer_id IN (SELECT id FROM answers WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202)"
dump questions "$QW"
dump answers "$QA"
dump answer_comments "$QAS"
dump question_topics "$QW"
dump users "id IN (2471,2472)"
dump user_profile_details "user_id IN (2471,2472)"
dump conversations "1=1"
dump conversation_participants "1=1"
dump private_messages "1=1"
dump notifications "1=1"
dump telegram_posts "1=1"
dump user_sessions "1=1"
echo "export bytes: $(wc -c < "$OUT")"
for t in questions answers answer_comments question_topics users user_profile_details conversations conversation_participants private_messages notifications telegram_posts user_sessions; do
  printf '%-30s %s\n' "$t" "$(grep -c "^INSERT INTO \`$t\`" "$OUT" || true)"
done
