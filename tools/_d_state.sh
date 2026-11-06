#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE"
echo "--- maintenance frame ---"
ls -l storage/framework/down 2>/dev/null || echo "NO storage/framework/down"
echo "--- artisan version ---"
php artisan --version
echo "--- migrate status (last 12) ---"
php artisan migrate:status 2>&1 | tail -12
echo "--- prod table counts via artisan ---"
php artisan tinker --execute 'foreach(["questions","answers","answer_comments","users"] as $t){ echo $t."=".DB::table($t)->count().PHP_EOL; }' 2>&1 | tr -d '\r'
echo "--- do the new columns exist on prod? ---"
php artisan tinker --execute '
$c=[];
foreach(["answers"=>["hidden_at","body_orig"],"questions"=>["authored_by_ai","updated_at","hub_priority","verify_score"],"users"=>["merged_into_user_id"]] as $t=>$cols){ foreach($cols as $col){ $c[]=$t.".".$col."=".(Schema::hasColumn($t,$col)?"yes":"no"); } }
foreach(["user_merges","question_slug_redirects","user_username_redirects"] as $tb){ $c[]=$tb."=".(Schema::hasTable($tb)?"yes":"no"); }
echo implode(", ",$c).PHP_EOL;' 2>&1 | tr -d '\r'
echo "--- marker ---"
cat "$HOME/domains/darkquora.com/.deployed-commit" 2>/dev/null || echo "no marker at domains/darkquora.com/.deployed-commit"
echo "--- dump on server ---"
ls -l /tmp/local2.sql /tmp/local2.sql.gz 2>&1 || true
