#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
for t in historical_answer_like_baselines question_likes question_topics notifications user_profile_details; do
  echo "== $t"
  mysql "${DSN[@]}" -N -B -e "SELECT index_name, seq_in_index, column_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='$t' ORDER BY index_name, seq_in_index" 2>&1 | head -4
done
