#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" -D "$DB_DATABASE" -N -B -e \
 "SELECT GROUP_CONCAT(DISTINCT topic_id) FROM question_topics WHERE question_id=7158 OR question_id BETWEEN 7185 AND 7202" 2>&1
