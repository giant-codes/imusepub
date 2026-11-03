# Dark Quora smoke runner (PowerShell twin of tools/smoke.sh).
#
# Reads the SAME tools/smoke-urls.txt with the same rules, so the manifest is exercised
# identically on a box without bash. Exits non-zero if anything differs.

param(
    [string]$Base = 'http://localhost/darkquora',
    [string]$Manifest = "$PSScriptRoot\smoke-urls.txt",
    [int]$Timeout = 60
)

$ProgressPreference = 'SilentlyContinue'

if (-not (Test-Path $Manifest)) { Write-Error "manifest not found: $Manifest"; exit 2 }

$pass = 0
$fail = 0
$failures = @()

foreach ($raw in Get-Content $Manifest) {
    $line = $raw.Trim()
    if ($line -eq '' -or $line.StartsWith('#')) { continue }

    $parts = $line -split '\s+'
    $path = $parts[0]
    $want = if ($parts.Count -gt 1) { $parts[1] } else { '200 301' }

    $code = (curl.exe -s -o NUL -w '%{http_code}' --max-time $Timeout "$Base$path") 2>$null
    if (-not $code) { $code = '000' }

    if (($want -split '\s+') -contains $code) {
        $pass++
        'ok   {0,-3} {1}' -f $code, $path
    } else {
        $fail++
        $failures += ('{0} (want {1}) {2}' -f $code, $want, $path)
        'FAIL {0,-3} {1}' -f $code, $path
    }
}

''
'passed {0}  failed {1}' -f $pass, $fail

if ($fail -gt 0) {
    ''
    'failures:'
    $failures | ForEach-Object { '  ' + $_ }
    exit 1
}

exit 0
