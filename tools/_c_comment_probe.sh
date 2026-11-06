#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
echo "--- prod comment 4130716 ---"
mysql "${DSN[@]}" -N -B -e "SELECT id, answer_id, LEFT(body,50), created_at FROM answer_comments WHERE id IN (4130716, 4693936, 4346715)" 2>&1
echo "--- prod: how many comment ids are below 4346716 (i.e. pre-snapshot) ---"
mysql "${DSN[@]}" -N -B -e "SELECT 'below_snapshot', COUNT(*) FROM answer_comments WHERE id < 4346716; SELECT 'above', COUNT(*) FROM answer_comments WHERE id >= 4346716" 2>&1
echo "--- prod comment-id band 4130000..4140000 sample ---"
mysql "${DSN[@]}" -N -B -e "SELECT MIN(id), MAX(id), COUNT(*) FROM answer_comments WHERE id BETWEEN 4120000 AND 4140000" 2>&1
