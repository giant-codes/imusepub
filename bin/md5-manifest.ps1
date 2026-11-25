$files = git ls-files app config database resources routes bin bootstrap 2>$null | Where-Object { $_ -match "\.(php|json)$" }
$out = New-Object System.Collections.Generic.List[string]
$md5 = [Security.Cryptography.MD5]::Create()
foreach ($f in $files) {
  if (-not (Test-Path $f)) { continue }
  $b = [IO.File]::ReadAllBytes($f)
  $ms = New-Object System.IO.MemoryStream
  for ($i = 0; $i -lt $b.Length; $i++) {
    if ($b[$i] -eq 13 -and ($i + 1) -lt $b.Length -and $b[$i + 1] -eq 10) { continue }
    $ms.WriteByte($b[$i])
  }
  $h = $md5.ComputeHash($ms.ToArray())
  $out.Add((($h | ForEach-Object { $_.ToString("x2") }) -join "") + "  " + $f)
  $ms.Dispose()
}
[IO.File]::WriteAllText("$PWD\manifest-lf.md5", ($out -join "`n") + "`n")
"lf_manifest=" + $out.Count