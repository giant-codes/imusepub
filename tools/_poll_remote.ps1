Param(
    [int]$DeadlineMinutes = 60,
    [string]$Log = '/tmp/dimp.log',
    [string]$DonePattern = 'import_rc='
)
$key = Join-Path $env:USERPROFILE '.ssh\id_ed25519'
$ssh = @('-o','BatchMode=yes','-o','IdentitiesOnly=yes','-i',$key,'-p','65002','u709919885@194.36.184.22')
$deadline = (Get-Date).AddMinutes($DeadlineMinutes)
$last = ''
$stable = 0
$sw = [Diagnostics.Stopwatch]::StartNew()
while ((Get-Date) -lt $deadline) {
    Start-Sleep -Seconds 15
    $out = (& ssh.exe @ssh "cat $Log 2>/dev/null; echo '###PROC###'; pgrep -c mysql 2>/dev/null || echo 0" 2>$null) | Out-String
    $parts = $out -split '###PROC###'
    $body = $parts[0]; $proc = ($parts[1] -replace '\s','')
    $done = if ($body -match $DonePattern) { 'YES' } else { 'no' }
    $tailLine = ($body.Trim() -split "`n" | Select-Object -Last 1)
    "{0,5}s proc={1} done={2} | {3}" -f [int]$sw.Elapsed.TotalSeconds, $proc, $done, $tailLine
    if ($body -eq $last) { $stable++ } else { $stable = 0; $last = $body }
    if ($done -eq 'YES') { "COMPLETE after $([int]$sw.Elapsed.TotalSeconds)s"; break }
    if ($proc -eq '0' -and $stable -ge 2) { "PROCESS GONE but no completion marker after $([int]$sw.Elapsed.TotalSeconds)s"; break }
}
if ((Get-Date) -ge $deadline) { "TIMEOUT at $([int]$sw.Elapsed.TotalSeconds)s" }
"===== final log ====="
(& ssh.exe @ssh "cat $Log" 2>$null)
