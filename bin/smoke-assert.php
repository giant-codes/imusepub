<?php
$f = json_decode(file_get_contents("docs/evidence/smoke-payload.json"), true);
$p = $f["payload"];
$q = DB::table("questions")->where("slug", $p["slug"])->first();
if (!$q) { echo "payload_assert=FAIL:no_question".PHP_EOL; return; }
$fail = [];
if ((int) $q->user_id !== (int) $p["question"]["author_user_id"]) { $fail[] = "q.author"; }
if ((string) $q->created_at !== $p["question"]["created_at"]) { $fail[] = "q.created_at"; }
if ((string) $q->published_at !== $p["question"]["created_at"]) { $fail[] = "q.published_at"; }
if ((int) DB::table("question_likes")->where("question_id", $q->id)->count() !== (int) $p["question"]["likes"]) { $fail[] = "q.likes"; }
$ans = DB::table("answers")->where("question_id", $q->id)->orderBy("id")->get();
if ($ans->count() !== count($p["answers"])) { $fail[] = "answers.count"; }
foreach ($ans as $i => $a) {
  if ((int) $a->user_id !== (int) $p["answers"][$i]["author_user_id"]) { $fail[] = "a$i.author"; }
  if ((string) $a->created_at !== $p["answers"][$i]["created_at"]) { $fail[] = "a$i.created_at"; }
  if ((int) DB::table("answer_likes")->where("answer_id", $a->id)->count() !== (int) $p["answers"][$i]["likes"]) { $fail[] = "a$i.likes"; }
  $cm = DB::table("answer_comments")->where("answer_id", $a->id)->orderBy("id")->get();
  if ($cm->count() !== count($p["answers"][$i]["comments"])) { $fail[] = "a$i.replies.count"; }
  foreach ($cm as $j => $c) {
    if ((int) $c->user_id !== (int) $p["answers"][$i]["comments"][$j]["author_user_id"]) { $fail[] = "a$i.c$j.author"; }
    if ((string) $c->created_at !== $p["answers"][$i]["comments"][$j]["created_at"]) { $fail[] = "a$i.c$j.created_at"; }
    if ((int) DB::table("comment_likes")->where("comment_id", $c->id)->count() !== (int) $p["answers"][$i]["comments"][$j]["likes"]) { $fail[] = "a$i.c$j.likes"; }
  }
}
echo "payload_assert=".($fail === [] ? "PASS" : "FAIL:".implode(",", $fail)).PHP_EOL;