#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
echo "--- direct count of the intended sets ---"
mysql "${DSN[@]}" -N -B -e "SELECT 'question_topics', COUNT(*) FROM question_topics WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202" 2>&1
mysql "${DSN[@]}" -N -B -e "SELECT 'answer_comments', COUNT(*) FROM answer_comments WHERE answer_id IN (SELECT id FROM answers WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202)" 2>&1
echo "--- mysqldump with subquery WHERE, stderr visible ---"
mysqldump "${DSN[@]}" answer_comments --no-create-info --complete-insert --skip-extended-insert --skip-comments \
  --where="answer_id IN (SELECT id FROM answers WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202)" 2>&1 | head -4
echo "--- row counts in the produced export file ---"
for t in questions answers answer_comments question_topics users conversations notifications telegram_posts user_sessions private_messages conversation_participants user_profile_details; do
  printf '%-28s %s\n' "$t" "$(grep -c "INSERT INTO \`$t\`" /tmp/b_export.sql || echo 0)"
done
echo "--- heads of the two suspicious tables in the file ---"
grep -n "^-- TABLE" /tmp/b_export.sql
