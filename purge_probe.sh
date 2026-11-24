#!/bin/sh
DB='mysql -N -B -u u709919885_imusepub -pAsiat@2904 u709919885_imusepub'
$DB 2>/dev/null <<'SQL'
SET @ids = (SELECT GROUP_CONCAT(id) FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%');
SET @aids = (SELECT GROUP_CONCAT(id) FROM answers WHERE question_id IN (SELECT id FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%'));
DELETE FROM comment_likes WHERE comment_id IN (SELECT id FROM answer_comments WHERE answer_id IN (SELECT id FROM answers WHERE question_id IN (SELECT id FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%')));
DELETE FROM answer_comments WHERE answer_id IN (SELECT id FROM answers WHERE question_id IN (SELECT id FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%'));
DELETE FROM answer_likes WHERE answer_id IN (SELECT id FROM answers WHERE question_id IN (SELECT id FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%'));
DELETE FROM answers WHERE question_id IN (SELECT id FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%');
DELETE FROM question_likes WHERE question_id IN (SELECT id FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%');
DELETE FROM question_topics WHERE question_id IN (SELECT id FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%');
DELETE FROM question_seo WHERE question_id IN (SELECT id FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%');
DELETE FROM questions WHERE title LIKE 'Debug insert%' OR title LIKE 'Command path probe%';
SELECT COUNT(*) AS questions_left FROM questions;
SELECT COUNT(*) AS scheduled_left FROM scheduled_discussions;
SQL
