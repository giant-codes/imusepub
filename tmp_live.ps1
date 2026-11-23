$S = 'ssh -n -p 65002 -o StrictHostKeyChecking=no u709919885@2.24.142.133'
$M = 'mysql -N -B -u u709919885_imusepub -pAsiat@2904 u709919885_imusepub -e'
$q = @(
  'SELECT COUNT(*) FROM users',
  'SELECT COUNT(*) FROM questions',
  'SELECT COUNT(*) FROM answers',
  'SELECT COUNT(*) FROM answer_comments',
  'SELECT COUNT(*) FROM question_likes',
  'SELECT MAX(id) FROM questions',
  'SELECT MAX(created_at) FROM users',
  'SELECT COUNT(*) FROM scheduled_discussions',
  'SELECT COUNT(*) FROM question_seo WHERE canonical_url LIKE "%localhost%"',
  'SELECT COUNT(*) FROM migrations'
)
$labels = @('users', 'questions', 'answers', 'comments', 'question_likes', 'max_question_id', 'max_user_created_at', 'scheduled_discussions', 'seo_canonical_localhost', 'migrations')
for ($i = 0; $i -lt $q.Count; $i++) {
  $cmd = "$S `"$M $($q[$i])`""
  $out = (cmd /c $cmd 2>$null) -join '|'
  "$($labels[$i])=$out"
}
