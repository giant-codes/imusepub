#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
mysql "${DSN[@]}" -N -B -e "
SELECT 'prod_baseline_rows', COUNT(*) FROM historical_comment_like_baselines
UNION ALL SELECT 'prod_mean_all', ROUND(AVG(like_count),4) FROM historical_comment_like_baselines
UNION ALL SELECT 'prod_nonzero_pct', ROUND(100*SUM(like_count>0)/COUNT(*),1) FROM historical_comment_like_baselines
UNION ALL SELECT 'prod_max', MAX(like_count) FROM historical_comment_like_baselines
UNION ALL SELECT 'prod_p50', (SELECT like_count FROM historical_comment_like_baselines ORDER BY like_count LIMIT 1 OFFSET (SELECT COUNT(*) DIV 2 FROM historical_comment_like_baselines))
" 2>&1
