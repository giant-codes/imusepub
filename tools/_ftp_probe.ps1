param([string]$Ip = '194.36.184.22')
$creds = @(
  @('u709919885','Asiat@2904'),
  @('u709919885@darkquora.com','Asiat@2904'),
  @('darkquora','Asiat@2904'),
  @('info@darkquora.com','Asiat@2904'),
  @('u709919885','darkquora')
)
foreach ($c in $creds) {
  $u = $c[0]; $p = $c[1]
  try {
    $t = New-Object System.Net.Sockets.TcpClient
    $t.Connect($Ip, 21)
    $st = $t.GetStream()
    $rd = New-Object System.IO.StreamReader($st)
    $wr = New-Object System.IO.StreamWriter($st)
    $wr.AutoFlush = $true
    Start-Sleep -Milliseconds 700
    $null = $rd.ReadLine()
    $wr.WriteLine("USER $u")
    Start-Sleep -Milliseconds 700
    $null = $rd.ReadLine()
    $wr.WriteLine("PASS $p")
    $line = ''
    for ($i = 0; $i -lt 10 -and $line -eq ''; $i++) { Start-Sleep -Milliseconds 700; if ($st.DataAvailable) { $line = $rd.ReadLine() } }
    "[$Ip] user=[$u] => " + $(if ($line -eq '') { 'NO RESPONSE' } else { $line })
    $t.Close()
  } catch {
    "[$Ip] user=[$u] => ERR " + $_.Exception.Message
  }
}
