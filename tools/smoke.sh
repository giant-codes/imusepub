#!/usr/bin/env bash
# Dark Quora smoke runner.
#
# Reads tools/smoke-urls.txt and requests each path. A line may carry an expected status
# ("/topics/lifestyle 404"); the default is 200 or 301. Exits non-zero if anything differs.
#
#   BASE=http://localhost/darkquora bash tools/smoke.sh
#
# POSIX sh compatible apart from the shebang, so `sh tools/smoke.sh` works too.

set -u

BASE="${BASE:-http://localhost/darkquora}"
MANIFEST="${MANIFEST:-$(dirname "$0")/smoke-urls.txt}"
TIMEOUT="${TIMEOUT:-60}"

if [ ! -f "$MANIFEST" ]; then
    echo "manifest not found: $MANIFEST" >&2
    exit 2
fi

pass=0
fail=0
failures=""

while IFS= read -r raw || [ -n "$raw" ]; do
    line="$(printf '%s' "$raw" | sed -e 's/[[:space:]]*$//')"
    case "$line" in
        ''|\#*) continue ;;
    esac

    path="$(printf '%s' "$line" | awk '{print $1}')"
    want="$(printf '%s' "$line" | awk '{print $2}')"
    [ -z "$want" ] && want="200 301"

    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time "$TIMEOUT" "${BASE}${path}" 2>/dev/null)"
    [ -z "$code" ] && code="000"

    ok=0
    for allowed in $want; do
        [ "$code" = "$allowed" ] && ok=1
    done

    if [ "$ok" = "1" ]; then
        pass=$((pass + 1))
        printf 'ok   %-3s %s\n' "$code" "$path"
    else
        fail=$((fail + 1))
        failures="${failures}${code} (want ${want}) ${path}\n"
        printf 'FAIL %-3s %s\n' "$code" "$path"
    fi
done < "$MANIFEST"

echo
echo "passed ${pass}  failed ${fail}"

if [ "$fail" -gt 0 ]; then
    echo
    echo "failures:"
    printf '%b' "$failures"
    exit 1
fi

exit 0
