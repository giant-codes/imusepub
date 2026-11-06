#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
Q() { mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e "$1" 2>&1; }
rm -f /tmp/b_authors.txt /tmp/b_users.txt
Q "SELECT DISTINCT imported_author_id FROM (
     SELECT imported_author_id FROM questions WHERE (id=7158 OR id BETWEEN 7185 AND 7202) AND imported_author_id IS NOT NULL
     UNION SELECT imported_author_id FROM answers WHERE (question_id=7158 OR question_id BETWEEN 7185 AND 7202) AND imported_author_id IS NOT NULL
     UNION SELECT c.imported_author_id FROM answer_comments c JOIN answers a ON a.id=c.answer_id WHERE (a.question_id=7158 OR a.question_id BETWEEN 7185 AND 7202) AND c.imported_author_id IS NOT NULL) x" > /tmp/b_authors.txt
Q "SELECT DISTINCT uid FROM (
     SELECT user_id uid FROM notifications WHERE user_id IS NOT NULL
     UNION SELECT user_id FROM conversation_participants
     UNION SELECT sender_user_id FROM private_messages WHERE sender_user_id IS NOT NULL
     UNION SELECT user_id FROM user_sessions
     UNION SELECT 2471 UNION SELECT 2472) y" > /tmp/b_users.txt
echo "referenced authors: $(wc -l < /tmp/b_authors.txt)"
echo "referenced users:   $(wc -l < /tmp/b_users.txt)"
echo "--- author id range (prod) ---"
Q "SELECT MIN(id), MAX(id), COUNT(*) FROM imported_discussion_authors"
echo "--- referenced author id range ---"
Q "SELECT MIN(imported_author_id), MAX(imported_author_id) FROM imported_discussion_authors WHERE id IN ($(paste -sd, /tmp/b_authors.txt))"
echo "--- referenced user id range ---"
echo "min=$(sort -n /tmp/b_users.txt | head -1) max=$(sort -n /tmp/b_users.txt | tail -1)"
echo "users >2472 referenced: $(awk '$1>2472' /tmp/b_users.txt | wc -l)"
awk '$1>2472' /tmp/b_users.txt | tr '\n' ' ' | head -c 400; echo
