cd 'c:\xampp\htdocs\darkquora'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$tables = @('admin_audit_logs','answer_comments','answer_likes','answers','conversation_participants','conversations','discussion_import_batch_files','discussion_import_batches','discussion_import_files','historical_answer_like_baselines','historical_comment_like_baselines','historical_question_like_baselines','mail_delivery_logs','migrations','notifications','private_messages','question_likes','question_seo','question_topics','questions','quesvi_admin_settings','user_profile_details','user_sessions','users')
$dir = 'c:\xampp\htdocs\darkquora\storage\backups\pk_local'
New-Item -ItemType Directory -Force -Path $dir | Out-Null
foreach ($t in $tables) {
    $cols = (& $mysql -h 127.0.0.1 -u root -N -B -D u709919885_quesvi -e "SELECT GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='$t' AND index_name='PRIMARY'" 2>$null)
    if (-not $cols) { Write-Output "NO PK local: $t"; continue }
    $c = $cols -split ','
    if ($c.Count -eq 1) { $sel = "COALESCE(``$($c[0])``,'-')" } else { $sel = "CONCAT(COALESCE(``$($c[0])``,'-'),'|',COALESCE(``$($c[1])``,'-'))" }
    & $mysql -h 127.0.0.1 -u root -N -B -D u709919885_quesvi -e "SELECT $sel FROM ``$t`` ORDER BY ``$($c[0])``" 2>$null | Set-Content "$dir\$t.txt"
    Write-Output ("$t keys=" + (Get-Content "$dir\$t.txt" | Measure-Object).Count)
}
