<?php
// Decode the OpenSSH private key header to see whether it is encrypted.
$f = 'C:/Users/kikom/.ssh/id_ed25519';
$s = file_get_contents($f);
preg_match('/-----BEGIN OPENSSH PRIVATE KEY-----(.*?)-----END/s', $s, $m);
$b = base64_decode(preg_replace('/\s+/', '', $m[1]));
$p = 15; // skip "openssh-key-v1\0"
$l = unpack('N', substr($b, $p, 4))[1]; $p += 4; $cipher = substr($b, $p, $l); $p += $l;
$l = unpack('N', substr($b, $p, 4))[1]; $p += 4; $kdf = substr($b, $p, $l); $p += $l;
$l = unpack('N', substr($b, $p, 4))[1]; $p += 4; $kdfopts = substr($b, $p, $l); $p += $l;
echo "cipher=[$cipher] kdf=[$kdf] encrypted=" . ($cipher !== 'none' ? 'YES' : 'no') . "\n";
echo "key file size=" . strlen($s) . "\n";
