#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
Q() { mysql "${DSN[@]}" -N -B -e "$1" 2>&1; }

QIDS="$(Q "SELECT GROUP_CONCAT(id) FROM questions WHERE id=7158 OR id BETWEEN 7185 AND 7202")"
AIDS="$(Q "SELECT GROUP_CONCAT(id) FROM answers WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202")"
echo "question ids: $(echo "$QIDS" | tr ',' '\n' | wc -l) · answer ids: $(echo "$AIDS" | tr ',' '\n' | wc -l)"

OUT=/tmp/b_export.sql
: > "$OUT"
dump() {
  echo "-- TABLE $1" >> "$OUT"
  mysqldump "${DSN[@]}" "$1" --no-create-info --complete-insert --skip-extended-insert --skip-comments \
    --skip-lock-tables --where="$2" 2>>/tmp/b_export.err >> "$OUT" || echo "DUMP FAILED: $1" >> /tmp/b_export.err
}
: > /tmp/b_export.err
dump questions "id IN ($QIDS)"
dump answers "id IN ($AIDS)"
dump answer_comments "answer_id IN ($AIDS)"
dump question_topics "question_id IN ($QIDS)"
dump users "id IN (2471,2472)"
dump user_profile_details "user_id IN (2471,2472)"
dump conversations "1=1"
dump conversation_participants "1=1"
dump private_messages "1=1"
dump notifications "1=1"
dump telegram_posts "1=1"
dump user_sessions "1=1"
echo "export bytes: $(wc -c < "$OUT")"
echo "--- stderr ---"; cat /tmp/b_export.err
echo "--- rows per table ---"
for t in questions answers answer_comments question_topics users user_profile_details conversations conversation_participants private_messages notifications telegram_posts user_sessions; do
  n=$(grep -c "INSERT INTO \`$t\`" "$OUT"); printf '%-28s %s\n' "$t" "$n"
done
