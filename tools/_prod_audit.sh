#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
q() { mysql -h "${DB_HOST:-localhost}" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e "$1" 2>&1; }

echo "### schema probes (1 = exists)"
for pair in "user_merges:table" "question_slug_redirects:table"; do
  t="${pair%%:*}"; echo "$t = $(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='$t'")"
done
for pair in "questions:hub_priority" "questions:verify_score" "questions:authored_by_ai" "questions:updated_at" "answers:body_orig" "users:merged_into_user_id" "user_profile_details:bio"; do
  t="${pair%%:*}"; c="${pair##*:}"
  echo "$t.$c = $(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='$t' AND column_name='$c'")"
done

echo "### counts and id ranges"
for t in questions answers answer_comments users topics conversations private_messages telegram_posts question_topics historical_answer_like_baselines content_like_adjustments; do
  echo "$t count=$(q "SELECT COUNT(*) FROM $t") min=$(q "SELECT MIN(id) FROM $t") max=$(q "SELECT MAX(id) FROM $t")"
done

echo "### timestamps"
echo "conversations max updated_at=$(q "SELECT MAX(updated_at) FROM conversations")"
echo "private_messages max created_at=$(q "SELECT MAX(created_at) FROM private_messages")"
echo "telegram_posts max created_at=$(q "SELECT MAX(created_at) FROM telegram_posts")"

echo "### id sets"
echo "--- USERS ---"
q "SELECT id FROM users ORDER BY id"
echo "--- END USERS ---"
echo "--- QUESTION_IDS ---"
q "SELECT id FROM questions ORDER BY id"
echo "--- END QUESTION_IDS ---"
echo "--- ANSWER_IDS ---"
q "SELECT id FROM answers ORDER BY id"
echo "--- END ANSWER_IDS ---"
