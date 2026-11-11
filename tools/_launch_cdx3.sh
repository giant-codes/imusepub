#!/usr/bin/env bash
# Detached launcher for the carding3 pipeline on the live server.
set -uo pipefail
cd /home/u709919885/domains/darkquora.com/public_html || exit 2

echo "runner here: $(pwd)/deploy/cdx3-prod-run.sh"
ls -l deploy/cdx3-prod-run.sh || exit 3

: > cdx3-prod.log
setsid nohup bash deploy/cdx3-prod-run.sh >> cdx3-prod.log 2>&1 < /dev/null &
echo "pid=$!"
sleep 2
echo "--- first lines ---"
head -5 cdx3-prod.log 2>/dev/null || echo "(log empty yet)"
echo "LAUNCHED"
