<?php
$now = now();
$m = fn($min) => $now->copy()->subMinutes($min)->format("Y-m-d H:i:s");
$payload = [
  "payload_version" => 2,
  "slug" => "smoke-20261125-a7c3",
  "topic_ids" => [40073],
  "question" => ["title" => "Smoke check: does one payload reproduce the identical thread on both servers", "body" => str_repeat("Smoke body used to prove a payload reproduces the same thread on both servers. ", 3), "author_user_id" => 546, "created_at" => $m(24), "likes" => 40],
  "answers" => [
    ["author_user_id" => 857, "body" => "First smoke answer body, long enough to clear validation.", "created_at" => $m(20), "likes" => 6, "comments" => [["author_user_id" => 1143, "body" => "Smoke reply body.", "created_at" => $m(15), "likes" => 2]]],
    ["author_user_id" => 1440, "body" => "Second smoke answer body, also comfortably long enough.", "created_at" => $m(8), "likes" => 9, "comments" => []],
  ],
];
file_put_contents("docs/evidence/smoke-payload.json", json_encode(["scheduled_at" => $m(25), "payload" => $payload], JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo "sched=".$m(25)." q=".$m(24)." a0=".$m(20)." r0=".$m(15)." a1=".$m(8).PHP_EOL;