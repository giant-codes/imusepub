<?php
$j = json_decode(file_get_contents("docs/evidence/canary-day.json"), true);
$fail = []; $lines = [];
foreach ($j as $idx => $it) {
  $p = $it["payload"];
  $q = DB::table("questions")->where("slug", $p["slug"])->first();
  if (!$q) { $fail[] = "#$idx missing"; continue; }
  $ok = true;
  if ((int)$q->user_id !== (int)$p["question"]["author_user_id"]) { $fail[]="#$idx q.author"; $ok=false; }
  if ((string)$q->created_at !== $p["question"]["created_at"]) { $fail[]="#$idx q.created_at"; $ok=false; }
  if ((string)$q->published_at !== $p["question"]["created_at"]) { $fail[]="#$idx q.published_at"; $ok=false; }
  $ql = DB::table("question_likes")->where("question_id",$q->id)->count();
  if ($ql !== (int)$p["question"]["likes"]) { $fail[]="#$idx q.likes $ql/" . $p["question"]["likes"]; $ok=false; }
  $ans = DB::table("answers")->where("question_id",$q->id)->orderBy("id")->get();
  if ($ans->count() !== count($p["answers"])) { $fail[]="#$idx answers.count"; $ok=false; }
  $stamps = [(string)$q->created_at];
  foreach ($ans as $i => $a) {
    $w = $p["answers"][$i] ?? null; if ($w === null) { continue; }
    if ((int)$a->user_id !== (int)$w["author_user_id"]) { $fail[]="#$idx a$i.author"; $ok=false; }
    if ((string)$a->created_at !== $w["created_at"]) { $fail[]="#$idx a$i.created_at"; $ok=false; }
    $al = DB::table("answer_likes")->where("answer_id",$a->id)->count();
    if ($al !== (int)$w["likes"]) { $fail[]="#$idx a$i.likes $al/" . $w["likes"]; $ok=false; }
    $stamps[] = (string)$a->created_at;
    $cm = DB::table("answer_comments")->where("answer_id",$a->id)->orderBy("id")->get();
    if ($cm->count() !== count($w["comments"])) { $fail[]="#$idx a$i.replies"; $ok=false; }
    foreach ($cm as $k => $c) {
      $wc = $w["comments"][$k] ?? null; if ($wc === null) { continue; }
      if ((int)$c->user_id !== (int)$wc["author_user_id"]) { $fail[]="#$idx a$i.c$k.author"; $ok=false; }
      if ((string)$c->created_at !== $wc["created_at"]) { $fail[]="#$idx a$i.c$k.created_at"; $ok=false; }
      $cl = DB::table("comment_likes")->where("comment_id",$c->id)->count();
      if ($cl !== (int)$wc["likes"]) { $fail[]="#$idx a$i.c$k.likes $cl/" . $wc["likes"]; $ok=false; }
      $stamps[] = (string)$c->created_at;
    }
  }
  if (count($stamps) !== count(array_unique($stamps))) { $fail[]="#$idx dup_ts"; $ok=false; }
  $lines[] = "#$idx|a=".$ans->count()."|ts=".count($stamps)."|ok=".($ok?1:0);
}
sort($lines);
echo implode(PHP_EOL, $lines).PHP_EOL;
echo "F_failures=".count($fail)." :: ".implode("; ", array_slice($fail,0,12)).PHP_EOL;
