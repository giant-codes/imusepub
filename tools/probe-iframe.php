<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$svc = $app->make(App\Services\MediaService::class);

$payloads = [
    'P1 valid youtube' => '<p>Watch this:</p><iframe width="640" height="360" src="https://www.youtube.com/embed/dQw4w9WgXcQ" frameborder="0" allowfullscreen></iframe>',
    'P2 evil host'     => '<p>Bad boy:</p><iframe src="https://evil.example/embed/abc"></iframe>',
    'P3 onload'        => '<p>Handler:</p><iframe src="https://www.youtube.com/embed/abc123" onload="alert(1)" width="100%" height="200"></iframe>',
    'P4 nocookie'      => '<iframe src="https://www.youtube-nocookie.com/embed/xyz"></iframe>',
    'P5 vimeo player'  => '<iframe src="https://player.vimeo.com/video/12345"></iframe>',
    'P6 plain http'    => '<iframe src="http://www.youtube.com/embed/http1"></iframe>',
    'P7 proto relative'=> '<iframe src="//www.youtube.com/embed/rel1"></iframe>',
    'P8 vimeo bare'    => '<iframe src="https://vimeo.com/999"></iframe>',
];

foreach ($payloads as $label => $html) {
    $out = $svc->sanitizeHtml($html);
    echo str_pad($label, 20), ' => ', $out, PHP_EOL;
    echo str_pad('', 20), '    iframe? ', (str_contains($out, '<iframe') ? 'YES' : 'no'),
        '  onload? ', (str_contains($out, 'onload') ? 'YES' : 'no'),
        '  lazy? ', (str_contains($out, 'loading="lazy"') ? 'YES' : 'no'),
        '  w/h? ', (str_contains($out, 'width="560"') && str_contains($out, 'height="315"') ? 'YES' : 'no'),
        PHP_EOL;
}

echo PHP_EOL, 'hasContent(only-iframe) = ', var_export($svc->hasContent('<iframe src="https://www.youtube.com/embed/x"></iframe>'), true), PHP_EOL;
