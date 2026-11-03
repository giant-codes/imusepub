<?php

use App\Services\MediaService;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

$svc = $app->make(MediaService::class);

$probe = [
    'h3' => '<h3>Heading three</h3>',
    'table 3 rows' => '<table><tr><td>r1c1</td><td>r1c2</td></tr><tr><td>r2c1</td><td>r2c2</td></tr><tr><td>r3c1</td><td>r3c2</td></tr></table>',
    'pre>code' => "<pre><code>line one\nline two</code></pre>",
    'ul' => '<ul><li>alpha</li><li>beta</li></ul>',
    'inline code' => '<p>Inline <code>span()</code> here.</p>',
    'h1' => '<h1>Heading one</h1>',
    'hr' => '<p>a</p><hr><p>b</p>',
    'iframe' => '<p>x</p><iframe src="https://example.com/e"></iframe><p>y</p>',
    'thead/tbody' => '<table><thead><tr><th>H</th></tr></thead><tbody><tr><td>D</td></tr></tbody></table>',
];

foreach ($probe as $label => $html) {
    printf("--- %s\nIN : %s\nOUT: %s\n\n", $label, preg_replace('/\s+/', ' ', $html), preg_replace('/\s+/', ' ', $svc->sanitizeHtml($html)));
}
