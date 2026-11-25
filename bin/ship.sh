#!/bin/sh
# Ship the tracked php/json tree to the live release, normalise line endings, verify by hash.
#
# Raw `scp` is forbidden from here on: the working tree is CRLF, it copies CRLF, and that silently
# dropped tree parity 365 -> 305 the first time it was done by hand.
#
# Run from the repo root:   sh bin/ship.sh
# Override with SHIP_HOST / SHIP_PORT. Exits non-zero on any mismatch.
set -e

HOST="${SHIP_HOST:-u709919885@2.24.142.133}"
PORT="${SHIP_PORT:-65002}"
REL="/home/u709919885/domains/imusepub.com/current"

echo "== ship: copying tracked dirs =="
for d in app config database resources routes bin; do
  scp -r -q -P "$PORT" -o StrictHostKeyChecking=no "$d" "$HOST:$REL/"
done

echo "== ship: building LF manifest =="
powershell -ExecutionPolicy Bypass -File bin/md5-manifest.ps1
scp -q -P "$PORT" -o StrictHostKeyChecking=no manifest-lf.md5 "$HOST:$REL/manifest-lf.md5"

echo "== ship: normalising to LF and verifying on the far side =="
ssh -n -p "$PORT" -o StrictHostKeyChecking=no "$HOST" "
  cd '$REL' || exit 1
  find app config database resources routes bin -type f -name '*.php' -print0 | xargs -0 sed -i 's/\r\$//'
  md5sum -c manifest-lf.md5 > /tmp/ship.txt 2>&1
  fail=\$(grep -c FAILED /tmp/ship.txt)
  miss=\$(grep -c 'open or read' /tmp/ship.txt)
  echo \"ship: fail=\$fail missing=\$miss\"
  grep -v ': OK' /tmp/ship.txt | head -20
  [ \"\$fail\" -eq 0 ] && [ \"\$miss\" -eq 0 ]
"

echo "== ship: OK =="
