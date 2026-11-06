# Poll a long-running job on a 5s interval with a hard deadline.
# Completion = process gone AND the metric unchanged for two consecutive polls.
# Usage: & .\tools\_poll.ps1 -Label restore -ProcName mysql -Artifact <path> [-Db <db>] [-Sql <sql>] [-DeadlineMinutes 45]
param(
    [string]$Label = 'job',
    [string]$ProcName = 'mysql',
    [string]$Db = 'darkquora_restore_test',
    [string]$Sql = 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()',
    [string]$Artifact = '',
    [int]$DeadlineMinutes = 45,
    [string]$MySql = 'C:\xampp\mysql\bin\mysql.exe'
)
$deadline = (Get-Date).AddMinutes($DeadlineMinutes)
$last = $null
$stable = 0
$sw = [Diagnostics.Stopwatch]::StartNew()
$metric = $null

while ((Get-Date) -lt $deadline) {
    Start-Sleep -Seconds 5
    $running = [bool](Get-Process $ProcName -ErrorAction SilentlyContinue)

    if ($Sql -ne '') {
        try { $metric = (& $MySql -h 127.0.0.1 -u root -N -B -D $Db -e $Sql 2>&1 | Select-Object -First 1) } catch { Write-Output "[$Label] poll error: $($_.Exception.Message)" }
    }
    $extra = ''
    if ($Artifact -ne '') {
        if (Test-Path $Artifact) {
            $bytes = (Get-Item $Artifact).Length
            $extra = ' artifactMB=' + [Math]::Round($bytes / 1MB, 1)
            if ($Sql -eq '') { $metric = $bytes }
        } elseif ($Sql -eq '') { $metric = -1 }
    }

    Write-Output ('[' + $Label + '] elapsed=' + [int]$sw.Elapsed.TotalSeconds + 's proc=' + $running + ' metric=' + $metric + $extra)

    if ($metric -eq $last) { $stable++ } else { $stable = 0; $last = $metric }
    if (-not $running -and $stable -ge 2) {
        Write-Output ('[' + $Label + '] DONE metric=' + $metric + ' after ' + [int]$sw.Elapsed.TotalSeconds + 's')
        exit 0
    }
}
Write-Output ('[' + $Label + '] TIMEOUT after ' + $DeadlineMinutes + 'm, metric stuck at ' + $last + ', proc=' + [bool](Get-Process $ProcName -ErrorAction SilentlyContinue))
exit 1
