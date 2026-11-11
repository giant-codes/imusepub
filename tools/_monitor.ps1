param([int]$Iterations = 8, [int]$SleepSeconds = 25)
$key = "$env:USERPROFILE\.ssh\id_ed25519"
for ($i = 1; $i -le $Iterations; $i++) {
    $code = (curl.exe -s -o NUL -w '%{http_code}' --max-time 12 https://darkquora.com/ 2>$null)
    $out = (ssh -n -o BatchMode=yes -o IdentitiesOnly=yes -o ConnectTimeout=12 -i $key -p 65002 u709919885@194.36.184.22 'echo SHELL_OK' 2>&1 | Out-String)
    $state = if ($out -match 'SHELL_OK') { 'shell=OK' } elseif ($out -match 'nologin') { 'shell=NOLOGIN' } elseif ($out -match 'Permission denied') { 'shell=DENIED' } else { 'shell=ERR' }
    "t{0} {1} live={2} at {3}" -f $i, $state, $code, (Get-Date -Format HH:mm:ss)
    if ($state -eq 'shell=OK' -and $code -eq '200') { break }
    Start-Sleep -Seconds $SleepSeconds
}
