<?php
$j = json_decode(file_get_contents("docs/evidence/canary-day.json"), true);
$slugs = array_map(fn($it)=>$it["payload"]["slug"], $j);
$ids = DB::table("questions")->whereIn("slug", $slugs)->orderBy("id")->pluck("id")->all();
echo "ids=".implode(",", $ids).PHP_EOL;
echo "count=".count($ids).PHP_EOL;