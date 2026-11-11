<?php
// Probe candidate origin IPs for the live site using PHP curl (OpenSSL TLS).
$ips = ['194.36.184.22', '145.14.156.41'];
foreach ($ips as $ip) {
    foreach ([80 => 'http', 443 => 'https'] as $port => $scheme) {
        $ch = curl_init("$scheme://darkquora.com/");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_RESOLVE => ["darkquora.com:$port:$ip"],
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER => true,
        ]);
        $r = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        $hlen = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $head = $r !== false ? substr($r, 0, min($hlen, 400)) : '';
        echo "$ip:$port => code=$code err=" . ($err ?: '-') . "\n";
        foreach (preg_split('/\r?\n/', (string) $head) as $line) {
            if (preg_match('/^(server|location|x-powered-by|x-shortname|cf-ray|set-cookie):/i', $line)) {
                echo "   $line\n";
            }
        }
    }
}
