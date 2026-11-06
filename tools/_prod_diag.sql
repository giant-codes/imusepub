SELECT 'A', COUNT(*) FROM questions WHERE id=7158;
SELECT 'B', COUNT(*) FROM questions WHERE id=72;
SELECT 'C', MIN(id), MAX(id), COUNT(*) FROM questions;
SELECT 'D', COUNT(*) FROM questions WHERE id BETWEEN 7145 AND 7215;
SELECT 'E', id, slug FROM questions WHERE slug LIKE 'does-a-vpn%';
SELECT 'F', id, slug FROM questions WHERE slug LIKE 'what-is-a-linkable-card%';
SELECT 'G', COUNT(*) FROM questions WHERE id > 8140;
SELECT 'H', id FROM questions ORDER BY id DESC LIMIT 5;
