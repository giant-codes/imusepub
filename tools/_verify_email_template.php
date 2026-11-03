<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\MailDelivery;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

$captured = [];
app('events')->listen(MessageSending::class, function (MessageSending $event) use (&$captured) {
    $captured[] = [
        'subject' => (string) $event->message->getSubject(),
        'html' => (string) ($event->message->getHtmlBody() ?? ''),
        'text' => (string) ($event->message->getTextBody() ?? ''),
    ];
});

$send = function (string $template, string $body, ?string $label = null, ?string $url = null) use (&$captured): array {
    $key = 'verify-tpl:'.$template.':'.Str::uuid();
    app(MailDelivery::class)->send('zzt_tpl@example.test', $template, 'A Dark Quora subject line', $body, $key, $label, $url);

    return end($captured);
};

$body = "Hello zzt_user001,\n\nzzt_user002 replied to your message on Dark Quora.\n\n"
    ."\"Yes, let us talk this afternoon.\"\n\n"
    ."Your original message:\n\n\"Just following up.\"\n\nWarm regards,\nThe Dark Quora Team";

$message = $send('support_reply', $body, 'Read the reply', 'http://localhost/darkquora/messages/42');
$html = $message['html'];
$text = $message['text'];

echo "== both parts are present ==\n";
ok($html !== '', 'HTML part rendered');
ok($text !== '', 'plain-text alternative rendered');
ok($message['subject'] === 'A Dark Quora subject line', 'subject is the caller-supplied one');

echo "== brand, colours and type ==\n";
ok(str_contains($html, 'Dark <span style="color:#35f58a;">Quora'), 'wordmark uses the brand green');
ok(substr_count($html, '#35f58a') >= 2, 'accent green appears (bar + button)');
ok(str_contains($html, '#050806') && str_contains($html, '#0a1310'), 'page and card backgrounds come from the site palette');
ok(str_contains($html, 'JetBrains Mono'), 'mono face is declared');
ok(! str_contains($html, 'Inter'), 'no Inter left in the email');
ok(str_contains($html, '@media (max-width:600px)'), 'mobile query present for narrow screens');

echo "== contrast (WCAG, measured) ==\n";
$contrast = static function (string $fg, string $bg): float {
    $lum = static function (string $hex): float {
        $hex = ltrim($hex, '#');
        $channels = [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
        $fn = static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : ((($c + 0.055) / 1.055) ** 2.4);

        return 0.2126 * $fn($channels[0]) + 0.7152 * $fn($channels[1]) + 0.0722 * $fn($channels[2]);
    };
    $a = $lum($fg);
    $b = $lum($bg);

    return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
};
$card = '#0a1310';
$page = '#050806';
$pairs = [
    'paragraph ink' => ['#cfdcd4', $card, 7.0],
    'quoted excerpt' => ['#d6e4dc', '#071009', 7.0],
    'eyebrow label' => ['#8b9a92', $card, 4.5],
    'paste-this hint' => ['#8b9a92', $card, 4.5],
    'footer body' => ['#9aa89f', $card, 4.5],
    'copyright line' => ['#84928a', $card, 4.5],
    'sent line (on page)' => ['#84928a', $page, 4.5],
    'body base (on page)' => ['#cfdcd4', $page, 4.5],
    'headline' => ['#f4faf6', $card, 7.0],
    'body links' => ['#39e59a', $card, 4.5],
    'footer links' => ['#8fd8b6', $card, 4.5],
    'button label' => ['#00180b', '#35f58a', 4.5],
    'brand accent' => ['#35f58a', $card, 4.5],
];
foreach ($pairs as $where => [$fg, $bg, $min]) {
    $ratio = $contrast($fg, $bg);
    ok($ratio >= $min, $where.' contrast '.number_format($ratio, 2).':1 (min '.$min.':1)');
}
foreach (['#cfdcd4', '#d6e4dc', '#8b9a92', '#9aa89f', '#84928a', '#f4faf6'] as $hex) {
    ok(str_contains($html, $hex), 'template uses '.$hex);
}
foreach (['#eaf4ee', '#c9d6ce', '#d5e4db', '#6f7d76', '#7f8d86', '#63706a', '#4f5b55', '#dbe6df', '#b9c9c0', '#c3d3ca', '#7d8b84', '#74827a', '#f2f8f4', '#ffffff'] as $old) {
    ok(! str_contains($html, $old), 'superseded '.$old.' is gone');
}
ok(str_contains($html, 'font-size:15px'), 'body copy is 15px');
ok(str_contains($html, 'line-height:1.75'), 'body leading is 1.75');
ok(! str_contains($html, 'font-size:9px'), 'no 9px text left');
ok(str_contains($html, 'font-size:12.5px') && str_contains($html, 'font-size:12px'), 'small print is 12-12.5px');
ok(substr_count($html, 'text-decoration:underline') >= 4, 'links are underlined, not colour-only');

echo "== structure, not a wall of text ==\n";
ok(str_contains($html, '<!doctype html>'), 'a real HTML document');
ok(substr_count($html, '<table') >= 5, 'table-based layout for email clients');
ok(str_contains($html, 'role="presentation"'), 'tables are marked presentational for a11y');
ok(str_contains($html, 'border-left:3px solid #2f8f5f'), 'quoted excerpts get a styled block');
ok(str_contains($html, 'New reply'), 'template eyebrow keyed off the template name');

echo "== call to action ==\n";
ok(str_contains($html, 'href="http://localhost/darkquora/messages/42"'), 'button links to the target');
ok(str_contains($html, '>Read the reply &rarr;'), 'button shows the caller label');
ok(str_contains($html, 'paste this into your browser'), 'a paste-able fallback URL is offered');
ok(substr_count($html, 'http://localhost/darkquora/messages/42') === 3, 'URL appears only as button href, fallback href and its visible text');
ok(str_contains($text, "Read the reply:\nhttp://localhost/darkquora/messages/42"), 'text part repeats the label and URL');

echo "== footer ==\n";
$contactEmail = (string) (app(App\Services\AdminSettings::class)->get('sender_email') ?: config('mail.from.address', 'info@darkquora.com'));
ok(str_contains($html, 'mailto:'.$contactEmail), 'contact address linked');
ok(str_contains($text, $contactEmail), 'text part carries the contact address');
ok(str_contains($text, 'Privacy: ') && str_contains($text, 'Sent '), 'text part carries policies and timestamp');

echo "== copy is escaped, text part mirrors it ==\n";
ok(str_contains($html, 'Yes, let us talk this afternoon.'), 'reply excerpt present in HTML');
ok(str_contains($text, 'Yes, let us talk this afternoon.'), 'reply excerpt present in text');
ok(str_contains($html, 'The Dark Quora Team'), 'sign-off carried through');
$xss = $send('activity_notification', "A <b>bold</b> & an ampersand\n\nSecond para", null, null);
ok(str_contains($xss['html'], '&lt;b&gt;bold&lt;/b&gt;') && str_contains($xss['html'], '&amp;'), 'raw markup in the body is escaped');

echo "== auto-detected action ==\n";
$auto = $send('verification', "Welcome.\n\nConfirm this address:\nhttp://localhost/darkquora/verify?token=abc\n\nExpires in one hour.", null, null);
ok(str_contains($auto['html'], 'Confirm my email &rarr;'), 'button label defaults from the template key');
ok(str_contains($auto['html'], 'href="http://localhost/darkquora/verify?token=abc"'), 'first bare URL becomes the button');

echo "== no URL means no button ==\n";
$plain = $send('smtp_test', "Just a note with no link at all.", null, null);
ok(! str_contains($plain['html'], 'paste this into your browser'), 'no CTA block when there is no URL');
ok(str_contains($plain['html'], 'Just a note with no link at all.'), 'body still renders');

DB::table('mail_delivery_logs')->where('recipient_hash', hash('sha256', 'zzt_tpl@example.test'))->delete();

echo "== one template for every email ==\n";
$appFiles = [];
$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'), FilesystemIterator::SKIP_DOTS));
foreach ($walk as $file) { if ($file->getExtension() === 'php') { $appFiles[] = $file->getPathname(); } }

$facadeFiles = [];
foreach ($appFiles as $path) {
    if (preg_match('/Mail::/', (string) file_get_contents($path))) { $facadeFiles[] = basename($path); }
}
sort($facadeFiles);
ok($facadeFiles === ['MailDelivery.php'], 'only MailDelivery touches the Mail facade (found: '.implode(', ', $facadeFiles).')');

$delivery = (string) file_get_contents(base_path('app/Services/MailDelivery.php'));
ok(str_contains($delivery, "HTML_VIEW = 'emails.transactional'"), 'HTML template is one named constant');
ok(str_contains($delivery, "TEXT_VIEW = 'emails.transactional-text'"), 'plain-text template is one named constant');
ok(str_contains($delivery, "Mail::send(['html' => self::HTML_VIEW, 'text' => self::TEXT_VIEW]"), 'both parts render from those constants');
ok(! str_contains($delivery, 'Mail::raw'), 'no plain-text Mail::raw path left');
ok(file_exists(resource_path('views/emails/transactional.blade.php')), 'the shared HTML template exists');
ok(file_exists(resource_path('views/emails/transactional-text.blade.php')), 'the shared text template exists');

// Every entry point must reach MailDelivery rather than building its own message.
$senders = [];
foreach (array_merge($appFiles, [base_path('routes/console.php')]) as $path) {
    $src = (string) file_get_contents($path);
    // app(MailDelivery::class)->send(...) for controllers/services, plus the injected
    // $this->mail->send(...) form used by SupportConversationMailer.
    $direct = preg_match_all('/MailDelivery::class\)->send\(/', $src, $found);
    $injected = preg_match_all('/\$this->mail->send\(/', $src, $foundInjected);
    if ($direct + $injected > 0) { $senders[$path] = $direct + $injected; }
}
ok(count($senders) >= 5, 'all '.count($senders).' email entry points go through MailDelivery::send');
ksort($senders);
foreach ($senders as $path => $count) { echo '   '.basename($path).' -> '.$count." send site(s)\n"; }

$sendersSource = '';
foreach (array_keys($senders) as $path) { $sendersSource .= (string) file_get_contents($path); }
ok(preg_match('/Mail::(raw|send|html)\(/', $sendersSource) === 0, 'no sender builds its own message outside MailDelivery');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
