<?php
$j = json_decode(file_get_contents("docs/evidence/canary-day.json"), true);
$n = 0;
foreach ($j as $it) {
  DB::table("scheduled_discussions")->insert(["status"=>"scheduled","scheduled_at"=>$it["scheduled_at"],"payload"=>json_encode($it["payload"]),"created_at"=>now(),"updated_at"=>now()]);
  $n++;
}
echo "inserted=".$n.PHP_EOL;