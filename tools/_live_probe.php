<?php
$ch = curl_init('https://darkquora.com/');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 25,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_HEADER => true,
]);
$r = curl_exec($ch);
echo 'code=' . curl_getinfo($ch, CURLINFO_HTTP_CODE) . ' err=' . curl_error($ch) . "\n";
echo substr((string) $r, 0, 400) . "\n";
