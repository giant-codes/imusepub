#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE" || exit 1
echo "=== boot check ==="
php artisan --version 2>&1 | head -2
echo -n "bootstrap/cache/config.php present: "; [ -f bootstrap/cache/config.php ] && echo yes || echo no
php artisan config:show app.url 2>/dev/null | tail -2
echo -n "app.key resolved: "; php artisan tinker --execute='echo empty(config("app.key"))?"NO":"yes";' 2>/dev/null || php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo empty(config("app.key"))?"NO":"yes";'
echo
echo "=== PART 1: production DB audit ==="
set -a; . ./.env; set +a
DBH="${DB_HOST:-localhost}"; DBN="${DB_DATABASE}"; DBU="${DB_USERNAME}"; DBP="${DB_PASSWORD}"
q() { mysql -h "$DBH" -u "$DBU" -p"$DBP" -D "$DBN" -N -B -e "$1" 2>/dev/null; }
echo "--- tables present ---"
q "SHOW TABLES" | tr '\n' ' '
echo
echo "--- row counts ---"
for t in questions answers answer_comments users topics conversations private_messages conversation_participants telegram_posts; do
  c=$(q "SELECT COUNT(*) FROM $t" 2>/dev/null)
  echo "$t = ${c:-ABSENT}"
done
echo "--- max(created_at) ---"
for t in questions answers answer_comments users; do
  echo "$t max_created = $(q "SELECT MAX(created_at) FROM $t")"
done
echo "--- rows created after 2026-11-04 18:00 ---"
for t in questions answers answer_comments users; do
  echo "$t after = $(q "SELECT COUNT(*) FROM $t WHERE created_at > '2026-11-04 18:00:00'")"
done
echo "--- schema probes ---"
echo "answers.hidden_at = $(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='answers' AND column_name='hidden_at'")"
echo "answers.body_orig = $(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='answers' AND column_name='body_orig'")"
echo "questions.authored_by_ai = $(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='questions' AND column_name='authored_by_ai'")"
echo "questions.updated_at = $(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='questions' AND column_name='updated_at'")"
echo "users.merged_into_user_id = $(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='merged_into_user_id'")"
echo "question_slug_redirects table = $(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='question_slug_redirects'")"
echo "user_merges table = $(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='user_merges'")"
echo "questions.hub_priority = $(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='questions' AND column_name='hub_priority'")"
echo "questions.verify_score = $(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='questions' AND column_name='verify_score'")"
echo "--- sanity values ---"
echo "max question id = $(q "SELECT MAX(id) FROM questions")"
echo "max answer id = $(q "SELECT MAX(id) FROM answers")"
echo "max user id = $(q "SELECT MAX(id) FROM users")"
