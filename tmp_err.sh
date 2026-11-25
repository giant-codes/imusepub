#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
grep -n "production.ERROR" storage/logs/laravel.log | tail -3 | cut -c1-240
echo ---count-errors-in-last-300---
tail -400 storage/logs/laravel.log | grep -c "production.ERROR"