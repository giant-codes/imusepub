#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
for d in app config database resources routes bin; do
  [ -d "$d" ] || continue
  find "$d" -type f -name "*.php" -print0 | xargs -0 sed -i "s/\r$//"
done
find config bin -type f -name "*.json" -print0 2>/dev/null | xargs -0 -r sed -i "s/\r$//"
md5sum -c manifest-lf.md5 > /tmp/vlf.txt 2>&1
echo fail=$(grep -c FAILED /tmp/vlf.txt)
echo missing=$(grep -c "open or read" /tmp/vlf.txt)
echo ok=$(grep -c ": OK" /tmp/vlf.txt)
echo ---nonok---
grep -v ": OK" /tmp/vlf.txt | head -8