#!/bin/sh
# Ship the tracked php/json tree to the live release, normalise line endings, verify by hash.
#
# Raw `scp` is forbidden from here on: the working tree is CRLF, it copies CRLF, and that silently
# dropped tree parity 365 -> 305 the first time it was done by hand.
#
# Run from the repo root:   sh bin/ship.sh
# Ship only existing live PHP, JSON, or shell files:   sh bin/ship.sh --files app/path.php bin/ship.sh
# Override with SHIP_HOST / SHIP_PORT. Exits non-zero on any mismatch.
set -e

HOST="${SHIP_HOST:-u709919885@2.24.142.133}"
PORT="${SHIP_PORT:-65002}"
REL="/home/u709919885/domains/imusepub.com/current"

finish() {
  ship_status=$?
  trap - EXIT

  echo "== ship: bringing the application up =="
  if ! ssh -n -p "$PORT" -o StrictHostKeyChecking=no "$HOST" "cd '$REL' && php artisan up"; then
    echo "ship: php artisan up failed" >&2
    [ "$ship_status" -ne 0 ] || ship_status=1
  fi

  echo "== ship: checking the production homepage =="
  if http_code=$(curl -sS --max-time 30 -o /dev/null -w '%{http_code}' https://imusepub.com/); then
    echo "ship: homepage HTTP $http_code"
    if [ "$http_code" != 200 ]; then
      [ "$ship_status" -ne 0 ] || ship_status=1
    fi
  else
    echo "ship: homepage request failed" >&2
    [ "$ship_status" -ne 0 ] || ship_status=1
  fi

  if [ "$ship_status" -eq 0 ]; then
    echo "== ship: OK =="
  fi
  exit "$ship_status"
}

trap finish EXIT
trap 'exit 129' HUP
trap 'exit 130' INT
trap 'exit 143' TERM

if [ "${1:-}" = --files ]; then
  shift
  [ "$#" -gt 0 ] || { echo 'ship: --files requires at least one path' >&2; exit 2; }

  for file do
    case "$file" in
      *[!a-zA-Z0-9_./-]*|*/../*|*/..|*/./*|*/.|*//*)
        echo 'ship: invalid file path' >&2
        exit 2
        ;;
      app/*|config/*|database/*|resources/*|routes/*|bin/*) ;;
      *) echo 'ship: file is outside the ship directories' >&2; exit 2 ;;
    esac
    case "$file" in
      *.php|*.json|*.sh) ;;
      *) echo 'ship: --files supports PHP, JSON, and shell files' >&2; exit 2 ;;
    esac
    git ls-files --error-unmatch -- "$file" >/dev/null
    [ -f "$file" ] && [ ! -L "$file" ] || { echo "ship: not a regular file: $file" >&2; exit 2; }
  done

  for file do
    digest=$(sed 's/\r$//' "$file" | sha256sum)
    digest=${digest%% *}
    sed 's/\r$//' "$file" | ssh -p "$PORT" -o StrictHostKeyChecking=no "$HOST" "
      set -eu
      cd '$REL'
      target='$file'
      [ -f \"\$target\" ] && [ \"\$(realpath -e -- \"\$target\")\" = \"\$(pwd -P)/\$target\" ]
      incoming=\$(mktemp -- \"\$target.ship.XXXXXXXX\")
      trap 'rm -f -- \"\$incoming\"' EXIT
      cat > \"\$incoming\"
      printf '%s  %s\n' '$digest' \"\$incoming\" | sha256sum -c --status
      chmod --reference=\"\$target\" \"\$incoming\"
      mv -f -- \"\$incoming\" \"\$target\"
      printf 'ship: verified %s (SHA-256 %s)\n' \"\$target\" '$digest'
    "
  done
  exit 0
fi

if [ "$#" -ne 0 ]; then
  echo 'Usage: sh bin/ship.sh [--files <tracked-file> ...]' >&2
  exit 2
fi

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
