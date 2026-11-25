#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
md5sum -c manifest-lf.md5 > /tmp/vlf2.txt 2>&1
echo fail=$(grep -c FAILED /tmp/vlf2.txt)
echo missing=$(grep -c "open or read" /tmp/vlf2.txt)
echo ok=$(grep -c ": OK" /tmp/vlf2.txt)
grep -v ": OK" /tmp/vlf2.txt | head -5