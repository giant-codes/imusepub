#!/usr/bin/env bash
set -uo pipefail
EXPECT_GZ="$1"
EXPECT_SQL="$2"
echo "--- uploaded .gz ---"
got_gz=$(sha256sum /tmp/local3.sql.gz | awk '{print $1}')
echo "gz  server=$got_gz"
echo "gz  local =$EXPECT_GZ"
[ "$got_gz" = "$EXPECT_GZ" ] || { echo "GZ CHECKSUM MISMATCH — aborting"; exit 1; }
echo "gz checksum OK"

echo "--- gunzip ---"
rm -f /tmp/local2.sql
gunzip -c /tmp/local3.sql.gz > /tmp/local2.sql
echo "sql bytes=$(stat -c %s /tmp/local2.sql)"
got_sql=$(sha256sum /tmp/local2.sql | awk '{print $1}')
echo "sql server=$got_sql"
echo "sql local =$EXPECT_SQL"
[ "$got_sql" = "$EXPECT_SQL" ] || { echo "SQL CHECKSUM MISMATCH — aborting"; exit 1; }
echo "sql checksum OK"
