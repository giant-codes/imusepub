#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
md5sum -c manifest.md5 2>/dev/null | grep FAILED | sed "s/: FAILED//" > /tmp/drift.txt
echo drift_count=$(wc -l < /tmp/drift.txt)
cat /tmp/drift.txt