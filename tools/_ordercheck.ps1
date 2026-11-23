foreach ($h in @('business-banking','statements','bank-drops')) {
    $tmp = Join-Path $env:TEMP ("ord-" + $h + ".html")
    & 'C:\Windows\System32\curl.exe' -s -o $tmp ("http://localhost/darkquora/topics/" + $h) | Out-Null
    $html = Get-Content $tmp -Raw
    $m = [regex]::Matches($html, 'q-like-action"[^>]*>.*?<span>(\d+)</span>')
    $nums = @()
    foreach ($x in $m) { $nums += [int]$x.Groups[1].Value }
    $sorted = $nums | Sort-Object -Descending
    $ok = (($nums -join ',') -eq ($sorted -join ','))
    "$h likes=$($nums -join ',') desc=$ok"
}
