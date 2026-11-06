#!/usr/bin/env bash
# Final live confirmation: no 5xx/403 anywhere on the surface, every public asset
# reachable, checklist green.
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"
H=(-H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https')

echo "=== A. all 76 top-level segments: only 500/403 are interesting ==="
bad=0
while read -r s; do
    [ -z "$s" ] && continue
    c=$(curl -s -o /dev/null -w '%{http_code}' "${H[@]}" --max-time 25 "http://127.0.0.1/$s")
    case "$c" in 500|502|503|403) echo "BAD $c /$s"; bad=$((bad+1));; esac
done < /tmp/f_segments.txt
echo "segments with 5xx/403: $bad"

echo
echo "=== B. every real file under public/ reachable ==="
find public -maxdepth 3 -type f ! -name '.htaccess' ! -name 'index.php' | sort > /tmp/pubfiles.txt
echo "public files: $(wc -l < /tmp/pubfiles.txt)"
miss=0
while IFS= read -r f; do
    rel="${f#public/}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 25 "http://127.0.0.1/$rel")
    if [ "$c" != "200" ]; then echo "MISS $c /$rel"; miss=$((miss+1)); fi
done < /tmp/pubfiles.txt
echo "unreachable public files: $miss"

echo
echo "=== C. checklist ==="
for u in / /guides /people /about /login /signup /terms /privacy /editorial-policy /sitemap.xml /robots.txt /topics /topics/method /what-is-carding /user/ronaldtorres; do
    c=$(curl -s -o /dev/null -w '%{http_code}' "${H[@]}" --max-time 25 "http://127.0.0.1$u")
    printf '%s %s\n' "$c" "$u"
done
