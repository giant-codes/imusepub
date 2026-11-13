<?php
$url = $argv[1];
$ctx = stream_context_create(['http' => ['timeout' => 60, 'ignore_errors' => true]]);
$body = (string) @file_get_contents($url, false, $ctx);
$status = 0;
if (isset($http_response_header[0]) && preg_match('# (\d{3}) #', $http_response_header[0], $m)) {
    $status = (int) $m[1];
}
echo 'status '.$status.' bytes '.strlen($body).PHP_EOL;
foreach (array_slice($argv, 2) as $needle) {
    printf("  %-28s %d\n", $needle, substr_count($body, $needle));
}
