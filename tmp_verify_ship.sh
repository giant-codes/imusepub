#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
md5sum -c manifest.md5 > /tmp/v.txt 2>&1
echo fail=$(grep -c FAILED /tmp/v.txt)
echo missing=$(grep -c "open or read" /tmp/v.txt)
echo ok=$(grep -c ": OK" /tmp/v.txt)
echo ---non-ok---
grep -v ": OK" /tmp/v.txt | head -10