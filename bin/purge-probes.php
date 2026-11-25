<?php
$qs = DB::table("questions")->where("slug","like","tick-probe%")->get(["id","slug"]);
foreach ($qs as $q) {
  $aids = DB::table("answers")->where("question_id",$q->id)->pluck("id")->all();
  $cids = $aids === [] ? [] : DB::table("answer_comments")->whereIn("answer_id",$aids)->pluck("id")->all();
  DB::table("question_likes")->where("question_id",$q->id)->delete();
  if ($aids !== []) { DB::table("answer_likes")->whereIn("answer_id",$aids)->delete(); }
  if ($cids !== []) { DB::table("comment_likes")->whereIn("comment_id",$cids)->delete(); }
  if ($cids !== []) { DB::table("answer_comments")->whereIn("id",$cids)->delete(); }
  if ($aids !== []) { DB::table("answers")->whereIn("id",$aids)->delete(); }
  DB::table("question_topics")->where("question_id",$q->id)->delete();
  DB::table("questions")->where("id",$q->id)->delete();
  echo "purged ".$q->id." ".$q->slug.PHP_EOL;
}
$n = DB::table("scheduled_discussions")->where("payload","like","%tick-probe%")->delete();
echo "purged_sched=".$n.PHP_EOL;
echo "left_q=".DB::table("questions")->where("slug","like","tick-probe%")->count()." left_sched=".DB::table("scheduled_discussions")->where("payload","like","%tick-probe%")->count().PHP_EOL;