#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
Q() { mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e "$1" 2>&1; }
echo "--- imported_author_id usage in the import set ---"
Q "SELECT 'questions', COUNT(*), COUNT(imported_author_id) FROM questions WHERE id=7158 OR id BETWEEN 7185 AND 7202
   UNION ALL SELECT 'answers', COUNT(*), COUNT(imported_author_id) FROM answers WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202
   UNION ALL SELECT 'comments', COUNT(*), COUNT(imported_author_id) FROM answer_comments WHERE answer_id IN (SELECT id FROM answers WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202)"
echo "--- distinct imported_author_id referenced ---"
Q "SELECT COUNT(DISTINCT imported_author_id) FROM (
     SELECT imported_author_id FROM questions WHERE (id=7158 OR id BETWEEN 7185 AND 7202) AND imported_author_id IS NOT NULL
     UNION SELECT imported_author_id FROM answers WHERE (question_id=7158 OR question_id BETWEEN 7185 AND 7202) AND imported_author_id IS NOT NULL
     UNION SELECT c.imported_author_id FROM answer_comments c JOIN answers a ON a.id=c.answer_id WHERE (a.question_id=7158 OR a.question_id BETWEEN 7185 AND 7202) AND c.imported_author_id IS NOT NULL) x"
echo "--- question_topics for the import set ---"
Q "SELECT COUNT(*) FROM question_topics WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202"
echo "--- is a separate user_id set on the twin answers (local side)? ---"
echo "--- prod questions columns of interest ---"
Q "SELECT COUNT(*) total, COUNT(user_id) with_user, COUNT(published_at) published, COUNT(verify_score) scored, COUNT(hub_priority) prioritised FROM questions WHERE id=7158 OR id BETWEEN 7185 AND 7202"
echo "--- prod answers: user_id / imported_author_status spread ---"
Q "SELECT IFNULL(imported_author_status,'(null)') st, COUNT(*) FROM answers WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202 GROUP BY st"
echo "--- notifications target/user refs ---"
Q "SELECT COUNT(*) total, COUNT(user_id) with_user, SUM(user_id IN (2471,2472)) ref_users, IFNULL(GROUP_CONCAT(DISTINCT target_type),'-') targets FROM notifications"
echo "--- conversations/participants/messages user refs ---"
Q "SELECT (SELECT COUNT(*) FROM conversations WHERE awaiting_user_id IS NOT NULL) conv_awaiting, (SELECT COUNT(DISTINCT user_id) FROM conversation_participants) cp_users, (SELECT COUNT(DISTINCT sender_user_id) FROM private_messages) msg_senders"
echo "--- user_sessions refs ---"
Q "SELECT COUNT(*) total, COUNT(DISTINCT user_id) users, SUM(user_id IN (2471,2472)) ref_import_users FROM user_sessions"
echo "--- telegram_posts refs ---"
Q "SELECT COUNT(*) total, IFNULL(GROUP_CONCAT(DISTINCT channel_id),'-') channels FROM telegram_posts"
