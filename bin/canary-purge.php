<?php
$j = json_decode(file_get_contents("docs/evidence/canary-day.json"), true);
$set = [];
foreach ($j as $it) { $set[$it["payload"]["slug"]] = true; }
$qP = 0; $sP = 0;
foreach (DB::table("scheduled_discussions")->get(["id","payload","published_question_id"]) as $r) {
  $p = json_decode((string) $r->payload, true);
  if (! isset($p["slug"]) || ! isset($set[$p["slug"]])) { continue; }
  if ($r->published_question_id) {
    $qid = (int) $r->published_question_id;
    $aids = DB::table("answers")->where("question_id",$qid)->pluck("id")->all();
    $cids = $aids === [] ? [] : DB::table("answer_comments")->whereIn("answer_id",$aids)->pluck("id")->all();
    DB::table("question_likes")->where("question_id",$qid)->delete();
    if ($aids !== []) { DB::table("answer_likes")->whereIn("answer_id",$aids)->delete(); }
    if ($cids !== []) { DB::table("comment_likes")->whereIn("comment_id",$cids)->delete(); }
    if ($cids !== []) { DB::table("answer_comments")->whereIn("id",$cids)->delete(); }
    if ($aids !== []) { DB::table("answers")->whereIn("id",$aids)->delete(); }
    DB::table("question_topics")->where("question_id",$qid)->delete();
    DB::table("questions")->where("id",$qid)->delete();
    $qP++;
  }
  DB::table("scheduled_discussions")->where("id",$r->id)->delete();
  $sP++;
}
echo "purged_q=".$qP." purged_sched=".$sP.PHP_EOL;
echo "left_sched=" . DB::table("scheduled_discussions")->count() . PHP_EOL;