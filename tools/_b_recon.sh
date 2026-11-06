#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
echo "SESSION_DRIVER=${SESSION_DRIVER}"
echo "CACHE_STORE=${CACHE_STORE}"
echo "--- does a sessions table exist and does the app use it? ---"
mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B \
  -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='sessions'" 2>&1
echo "--- what writes user_sessions ---"
grep -rl "user_sessions" app/Http/Middleware app/Services 2>/dev/null | head -5
echo "--- comments attached to the 332 answers we plan to import ---"
mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e \
  "SELECT COUNT(*) FROM answer_comments c JOIN answers a ON a.id=c.answer_id WHERE a.question_id BETWEEN 7185 AND 7202 OR a.question_id=7158" 2>&1
echo "--- answer + question row counts for the import set ---"
mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e \
  "SELECT (SELECT COUNT(*) FROM questions WHERE id=7158 OR id BETWEEN 7185 AND 7202) q, (SELECT COUNT(*) FROM answers WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202) a, (SELECT COUNT(*) FROM users WHERE id IN (2471,2472)) u, (SELECT COUNT(*) FROM conversations) c, (SELECT COUNT(*) FROM private_messages) m, (SELECT COUNT(*) FROM conversation_participants) cp, (SELECT COUNT(*) FROM notifications) n, (SELECT COUNT(*) FROM telegram_posts) t, (SELECT COUNT(*) FROM user_sessions) s" 2>&1
echo "--- max ids on prod (for context) ---"
mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e \
  "SELECT (SELECT MAX(id) FROM questions) q, (SELECT MAX(id) FROM answers) a, (SELECT MAX(id) FROM users) u, (SELECT MAX(id) FROM conversations) c, (SELECT MAX(id) FROM notifications) n, (SELECT MAX(id) FROM telegram_posts) t, (SELECT MAX(id) FROM user_sessions) s" 2>&1
echo "--- pairing check: prod 7185-7202 vs local 7204-7221 slugs ---"
mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e \
  "SELECT id, slug FROM questions WHERE id BETWEEN 7185 AND 7202 ORDER BY id" 2>&1
echo "--- prod telegram/user_sessions/notifications column sets ---"
for t in notifications telegram_posts user_sessions conversations private_messages conversation_participants; do
  echo "== $t"; mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e "SHOW COLUMNS FROM $t" 2>&1 | awk '{print $1}' | tr '\n' ' '; echo
done
