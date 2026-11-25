#!/bin/sh
cd ~/domains/imusepub.com || exit 1
R=releases/202611240217
B=$R.pre-ship-$(date +%Y%m%d%H%M)
mkdir -p "$B"
for d in app config database resources routes bin; do [ -e "$R/$d" ] && cp -a "$R/$d" "$B/" ; done
cd "$R" || exit 1
tar -xzf ~/ship-stale.tar.gz
php artisan config:clear >/dev/null 2>&1
echo backup=$B
echo ---verify---
md5sum -c manifest.md5 2>&1 | grep -v ": OK" | head -20
echo fail=$(md5sum -c manifest.md5 2>/dev/null | grep -c FAILED)
echo missing=$(md5sum -c manifest.md5 2>&1 | grep -c "open or read")