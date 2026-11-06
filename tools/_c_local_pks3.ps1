cd 'c:\xampp\htdocs\darkquora'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$dir = 'c:\xampp\htdocs\darkquora\storage\backups\pk_local'
foreach ($t in @('discussion_import_batches','discussion_import_files','discussion_import_batch_files')) {
    $cols = (& $mysql -h 127.0.0.1 -u root -N -B -D u709919885_quesvi -e "SELECT GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='$t' AND index_name='PRIMARY'" 2>$null)
    $c = $cols -split ','
    if ($c.Count -eq 1) { $sel = "COALESCE(``$($c[0])``,'-')" } else { $sel = "CONCAT(COALESCE(``$($c[0])``,'-'),'|',COALESCE(``$($c[1])``,'-'))" }
    & $mysql -h 127.0.0.1 -u root -N -B -D u709919885_quesvi -e "SELECT $sel FROM ``$t`` ORDER BY ``$($c[0])``" 2>$null | Set-Content "$dir\$t.txt"
    Write-Output "$t regenerated"
}
