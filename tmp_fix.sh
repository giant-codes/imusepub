#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
sed -i "s#logs/pubtick.log#logs/publish-scheduled.log#" routes/console.php
grep -n publish-scheduled routes/console.php