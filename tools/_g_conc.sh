#!/usr/bin/env bash
# Is the 2002 correlated with concurrency? Run the same set at P=1 and P=5, and
# sample the account's live MySQL connection count while doing it.
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"
W=/tmp/conc
rm -rf "$W"; mkdir -p "$W"; cd "$W"

php -r '$e=[];foreach(file(getenv("HOME")."/domains/darkquora.com/public_html/.env") as $l){if(preg_match("/^([A-Z_]+)=(.*)$/",trim($l),$m))$e[$m[1]]=trim($m[2],"\"'\''");}
file_put_contents("/tmp/conc/dbu",$e["DB_USERNAME"]);file_put_contents("/tmp/conc/dbp",$e["DB_PASSWORD"]);'

DBU=$(cat "$W/dbu"); DBP=$(cat "$W/dbp")
conn_count() { mysql -u "$DBU" -p"$DBP" -N -B -e "SELECT COUNT(*) FROM information_schema.processlist WHERE user='$DBU'" 2>/dev/null; }
echo "idle connections for the db user: $(conn_count)"

grep -ho 'https://darkquora\.com[^<]*' "$HOME"/domains/darkquora.com/public_html/public/sitemap-*.xml | sort -u | grep '/answers/' | head -60 > urls.txt
echo "urls=$(wc -l < urls.txt)"

hit() {
    p="${1#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    [ "$c" != "200" ] && echo "$c $p"
    true
}
export -f hit

for p in 1 5; do
    ( while true; do c=$(conn_count); echo "$c" ; sleep 0.5; done ) > "conn.$p.txt" 2>/dev/null &
    mon=$!
    xargs -a urls.txt -P "$p" -d '\n' -I{} bash -c 'hit "$@"' _ {} > "bad.$p.txt" 2>&1
    kill $mon 2>/dev/null
    sleep 1
    peak=$(sort -n "conn.$p.txt" | tail -1)
    echo "P=$p non200=$(wc -l < "bad.$p.txt") peak_user_connections=$peak"
done
