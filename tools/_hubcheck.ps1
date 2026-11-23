$hubs = @('bank-drops','bank-takeover','business-banking','statements')
foreach ($h in $hubs) {
    $tmp = Join-Path $env:TEMP ("hub-" + $h + ".html")
    $code = & 'C:\Windows\System32\curl.exe' -s -o $tmp -w '%{http_code}' ("http://localhost/darkquora/topics/" + $h)
    $html = Get-Content $tmp -Raw
    $cards = ([regex]::Matches($html, 'q-question-card')).Count
    $lede = ([regex]::Matches($html, 'q-hub-lede')).Count
    $block = ([regex]::Matches($html, 'q-hub-top-list')).Count
    "$h code=$code cards=$cards lede=$lede topblock=$block"
}
