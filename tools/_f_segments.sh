#!/usr/bin/env bash
# Probe every top-level route segment against the ORIGIN (no edge cache).
set -uo pipefail
BASE_PORT="${1:-80}"
SCHEME="${2:-http}"
cd "$HOME/domains/darkquora.com/public_html"
while read -r s; do
    [ -z "$s" ] && continue
    out=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "${SCHEME}://127.0.0.1:${BASE_PORT}/${s}")
    code=${out%% *}
    case "$code" in
        200|301|302) mark="ok" ;;
        *) mark="**BAD**" ;;
    esac
    printf '%-8s %s  %s\n' "$code" "$mark" "/$s"
done < /tmp/f_segments.txt
