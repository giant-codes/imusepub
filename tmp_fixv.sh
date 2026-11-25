#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
sed -i "s/\r$//" app/Console/Commands/RealismVerifyCommand.php
echo -n live_md5=; md5sum app/Console/Commands/RealismVerifyCommand.php | cut -d" " -f1
echo -n live_cr=; grep -c $'\r' app/Console/Commands/RealismVerifyCommand.php