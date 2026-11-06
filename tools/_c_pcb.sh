#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
mysql "${DSN[@]}" -N -B -e "SELECT COUNT(*), ROUND(AVG(like_count),4), ROUND(100*SUM(like_count>0)/COUNT(*),1), MAX(like_count) FROM historical_comment_like_baselines" 2>&1
echo "(rows, mean, nonzero_pct, max)"
