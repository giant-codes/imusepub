<?php

declare(strict_types=1);

/** How many of the first 45 landing cards are the priority batch, per feed seed, using the same
 *  ordering as QuesviController::leadWithPriorityTopics. Ad hoc check. */

$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=u709919885_quesvi;charset=utf8mb4', 'root', '');

$topics = ['carding' => 273, 'hacking' => 11, 'method' => 2247, 'methods' => 31, 'banks' => 272,
    'cards' => 203, 'cashout' => 179, 'archive' => 5005, 'security' => 1189, 'crypto' => 932,
    'fullz' => 234, 'cybersecurity' => 92];
$case = 'CASE lt.slug';
$bindNames = [];
foreach ($topics as $slug => $size) {
    $case .= ' WHEN ? THEN '.max(1, $size);
}
$case .= ' ELSE NULL END';
$rank = '(SELECT MIN('.$case.') FROM question_topics AS lqt JOIN topics AS lt ON lt.id = lqt.topic_id WHERE lqt.question_id = q.id)';

// Add a placeholder per topic inside the correlated subquery, so 12 params per statement.
$params = [];
$sql = 'SELECT q.id, '.$rank.' AS lead_rank FROM questions AS q'
    .' WHERE q.hidden_at IS NULL AND q.published_at IS NOT NULL AND q.audience = "public"'
    .' ORDER BY lead_rank IS NULL ASC, q.hub_priority DESC, RAND(?) * COALESCE(lead_rank, 4000) ASC, q.id ASC'
    .' LIMIT 45';

$stmt = $pdo->prepare($sql);
$isLead = $pdo->query('SELECT id FROM questions WHERE hub_priority = 5')->fetchAll(PDO::FETCH_COLUMN);
$lead = array_flip($isLead);

foreach ([7, 99, 12345, 3, 11, 42, 500, 777, 2026, 31337, 8, 64] as $seed) {
    $args = array_merge(array_values($topics), [$seed]);
    $stmt->execute($args);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $mine = 0;
    foreach ($ids as $id) {
        if (isset($lead[$id])) { $mine++; }
    }
    printf("seed=%-6d cards=%d priority=%d first=%d..%d\n", $seed, count($ids), $mine, min($ids), max($ids));
}

