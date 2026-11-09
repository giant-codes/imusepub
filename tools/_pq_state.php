<?php

declare(strict_types=1);

/** Ad hoc: state of the priority batch after import and repair. */

$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=u709919885_quesvi;charset=utf8mb4', 'root', '');

$ids = $pdo->query('SELECT id FROM questions WHERE hub_priority = 5 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$in = implode(',', array_map('intval', $ids));
printf("lead_questions=%d\n", count($ids));
printf("without_topics=%d\n", (int) $pdo->query('SELECT COUNT(*) FROM questions q WHERE q.hub_priority = 5 AND NOT EXISTS (SELECT 1 FROM question_topics qt WHERE qt.question_id = q.id)')->fetchColumn());

$row = $pdo->query('SELECT body FROM questions WHERE hub_priority = 5 ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
printf("sample_body=%s\n", str_replace("\n", ' | ', (string) $row['body']));
printf("bodies_containing_metadata=%d\n", (int) $pdo->query("SELECT COUNT(*) FROM questions WHERE hub_priority = 5 AND (body LIKE '%Focus keyword%' OR body LIKE '%Search intent%')")->fetchColumn());

$likes = $pdo->query('SELECT MIN(qv.c) lo, MAX(qv.c) hi, SUM(qv.c = 0) z FROM ('
    .'SELECT q.id, COALESCE((SELECT COUNT(*) FROM question_likes ql WHERE ql.question_id = q.id),0)'
    .' + COALESCE((SELECT like_count FROM historical_question_like_baselines b WHERE b.question_id = q.id),0) AS c'
    .' FROM questions q WHERE q.hub_priority = 5) qv')->fetch(PDO::FETCH_ASSOC);
printf("question_likes: min=%d max=%d zeros=%d\n", (int) $likes['lo'], (int) $likes['hi'], (int) $likes['z']);

$answerLikes = $pdo->query('SELECT COUNT(*) n, MIN(b.like_count) lo, MAX(b.like_count) hi FROM answers a JOIN historical_answer_like_baselines b ON b.answer_id = a.id WHERE a.question_id IN ('.$in.')')->fetch(PDO::FETCH_ASSOC);
printf("answer_baselines: n=%d min=%d max=%d\n", (int) $answerLikes['n'], (int) $answerLikes['lo'], (int) $answerLikes['hi']);

$replyLikes = $pdo->query('SELECT COUNT(*) n, MIN(b.like_count) lo, MAX(b.like_count) hi, SUM(b.like_count = 0) z FROM answer_comments c JOIN historical_comment_like_baselines b ON b.comment_id = c.id WHERE c.answer_id IN (SELECT id FROM answers WHERE question_id IN ('.$in.'))')->fetch(PDO::FETCH_ASSOC);
printf("reply_baselines: n=%d min=%d max=%d zeros=%d\n", (int) $replyLikes['n'], (int) $replyLikes['lo'], (int) $replyLikes['hi'], (int) $replyLikes['z']);

printf("slugs_null=%d\n", (int) $pdo->query('SELECT COUNT(*) FROM questions WHERE hub_priority = 5 AND slug IS NULL')->fetchColumn());
printf("published_at_min_max=%s\n", implode('..', array_map('strval', $pdo->query('SELECT MIN(published_at) a, MAX(published_at) b FROM questions WHERE hub_priority = 5')->fetch(PDO::FETCH_NUM))));
