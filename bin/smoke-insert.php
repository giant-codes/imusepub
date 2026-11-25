<?php
$f = json_decode(file_get_contents("docs/evidence/smoke-payload.json"), true);
$id = DB::table("scheduled_discussions")->insertGetId(["status"=>"scheduled","scheduled_at"=>$f["scheduled_at"],"payload"=>json_encode($f["payload"]),"created_at"=>now(),"updated_at"=>now()]);
echo "sched_id=".$id.PHP_EOL;