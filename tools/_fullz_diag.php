<?php

declare(strict_types=1);

/** Throwaway diagnostic: where the fullz batch sits in the feed order. */

$p = new PDO('mysql:host=127.0.0.1;dbname=u709919885_quesvi', 'u709919885_quesvi', 'Asiat@2904');
$q = static fn (string $sql) => $p->query($sql)->fetchColumn();

$r = $p->query('select min(id),max(id),min(published_at),max(published_at) from questions where title like "%fullz%" and id between 8800 and 9100')->fetch(PDO::FETCH_NUM);
echo 'batch id range: ', $r[0], '..', $r[1], ' published: ', $r[2], '..', $r[3], PHP_EOL;

echo 'total public live questions: ', $q("select count(*) from questions where audience='public' and hidden_at is null and published_at is not null"), PHP_EOL;
echo 'public questions NEWER than our newest: ', $q("select count(*) from questions where audience='public' and hidden_at is null and published_at > '2026-08-16'"), PHP_EOL;

$dist = $p->query("select substring(published_at,1,7) m, count(*) c from questions where audience='public' and hidden_at is null and published_at >= '2026-01-01' group by m order by m")->fetchAll(PDO::FETCH_ASSOC);
foreach ($dist as $d) {
    echo 'published ', $d['m'], ': ', $d['c'], PHP_EOL;
}

// Is anything dated later than the newest published_at in the whole table?
echo 'global max published_at: ', $q('select max(published_at) from questions'), PHP_EOL;
echo 'public NEWER than our newest (landing offset): ', $q("select count(*) from questions where audience='public' and hidden_at is null and published_at > '2026-11-06 09:07:00'"), PHP_EOL;
echo 'public BEFORE 2026-11-06: ', $q("select count(*) from questions where audience='public' and hidden_at is null and published_at < '2026-11-06 09:07:00'"), PHP_EOL;

// Does the fullz hub surface them, and how big is that hub?
echo 'fullz hub size: ', $q("select count(*) from question_topics qt join topics t on t.id=qt.topic_id where t.slug='fullz'"), PHP_EOL;
echo 'our batch hub_priority distribution: ', $q('select count(distinct hub_priority) from questions where id between 8835 and 9034'), PHP_EOL;
$hp = $p->query('select min(hub_priority),max(hub_priority),min(rank_score),max(rank_score) from questions where id between 8835 and 9034')->fetch(PDO::FETCH_NUM);
echo 'our batch hub_priority: ', var_export($hp[0], true), '..', var_export($hp[1], true), ' rank_score: ', var_export($hp[2], true), '..', var_export($hp[3], true), PHP_EOL;
