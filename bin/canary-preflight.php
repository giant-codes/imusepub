<?php
$j = json_decode(file_get_contents("docs/evidence/canary-day.json"), true);
$slugs = []; $titles = [];
foreach ($j as $it) { $slugs[] = $it["payload"]["slug"]; $titles[] = $it["payload"]["question"]["title"]; }
$dupS = count($slugs) - count(array_unique($slugs));
$dupT = count($titles) - count(array_unique($titles));
$dbS = DB::table("questions")->whereIn("slug", $slugs)->count();
$dbT = DB::table("questions")->whereIn("title", $titles)->count();
$prior = DB::table("scheduled_discussions")->whereIn("payload", array_map(fn($p)=>json_encode($p), array_column($j,"payload")))->count();
echo "db=".DB::getDatabaseName()." items=".count($j)." dup_slug_in_file=".$dupS." dup_title_in_file=".$dupT." slug_in_db=".$dbS." title_in_db=".$dbT." prior_rows=".$prior.PHP_EOL;
echo "offset=".DB::selectOne("SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS o")->o." now=".now().PHP_EOL;