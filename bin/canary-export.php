<?php
$j = json_decode(file_get_contents("docs/evidence/canary-day.json"), true);
$out = ["exported_at" => now()->format("Y-m-d H:i:s"), "db" => DB::getDatabaseName(), "items" => []];
foreach ($j as $idx => $it) {
  $p = $it["payload"];
  $q = DB::table("questions")->where("slug", $p["slug"])->first();
  if (! $q) { continue; }
  $entry = ["index" => $idx, "scheduled_at" => $it["scheduled_at"], "payload" => $p, "question" => ["id"=>(int)$q->id,"slug"=>$q->slug,"title"=>$q->title,"user_id"=>(int)$q->user_id,"created_at"=>(string)$q->created_at,"updated_at"=>(string)$q->updated_at,"published_at"=>(string)$q->published_at,"likes"=>DB::table("question_likes")->where("question_id",$q->id)->count()], "answers" => []];
  foreach (DB::table("answers")->where("question_id",$q->id)->orderBy("id")->get() as $a) {
    $ae = ["id"=>(int)$a->id,"user_id"=>(int)$a->user_id,"body"=>$a->body,"created_at"=>(string)$a->created_at,"likes"=>DB::table("answer_likes")->where("answer_id",$a->id)->count(),"comments"=>[]];
    foreach (DB::table("answer_comments")->where("answer_id",$a->id)->orderBy("id")->get() as $c) {
      $ae["comments"][] = ["id"=>(int)$c->id,"user_id"=>(int)$c->user_id,"body"=>$c->body,"created_at"=>(string)$c->created_at,"likes"=>DB::table("comment_likes")->where("comment_id",$c->id)->count()];
    }
    $entry["answers"][] = $ae;
  }
  $out["items"][] = $entry;
}
file_put_contents("docs/evidence/canary-day-export.json", json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "exported_items=".count($out["items"])." db=".$out["db"].PHP_EOL;