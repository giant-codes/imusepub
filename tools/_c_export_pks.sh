#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
rm -rf /tmp/subset; mkdir -p /tmp/subset
TABLES="admin_audit_logs answer_comments answer_likes answers conversation_participants conversations discussion_import_batch_files discussion_import_batches discussion_import_files historical_answer_like_baselines historical_comment_like_baselines historical_question_like_baselines mail_delivery_logs migrations notifications private_messages question_likes question_seo question_topics questions quesvi_admin_settings user_profile_details user_sessions users"
Q() { local out; out=$(mysql "${DSN[@]}" -N -B -e "$1" 2>/dev/null) || out=$(mysql "${DSN[@]}" -N -B -e "$1" 2>/dev/null); printf '%s' "$out"; }
rm -rf /tmp/subset; mkdir -p /tmp/subset
TABLES="admin_audit_logs answer_comments answer_likes answers conversation_participants conversations discussion_import_batch_files discussion_import_batches discussion_import_files historical_answer_like_baselines historical_comment_like_baselines historical_question_like_baselines mail_delivery_logs migrations notifications private_messages question_likes question_seo question_topics questions quesvi_admin_settings user_profile_details user_sessions users"
for t in $TABLES; do
  cols=$(Q "SELECT GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='$t' AND index_name='PRIMARY'")
  if [ -z "$cols" ]; then echo "NO PK: $t"; continue; fi
  c1="${cols%%,*}"
  if [ "$c1" = "$cols" ]; then
    sel="COALESCE(\`$c1\`,'-')"
  else
    c2="${cols##*,}"
    sel="CONCAT(COALESCE(\`$c1\`,'-'),'|',COALESCE(\`$c2\`,'-'))"
  fi
  Q "SELECT $sel FROM \`$t\` ORDER BY $c1" > "/tmp/subset/$t.txt"
  printf '%-38s %8d keys\n' "$t" "$(wc -l < "/tmp/subset/$t.txt")"
done
tar czf /tmp/subset.tgz -C /tmp subset
echo "tgz bytes=$(wc -c < /tmp/subset.tgz)"
