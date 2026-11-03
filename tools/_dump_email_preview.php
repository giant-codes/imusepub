<?php

/**
 * Renders the real transactional email to public/email-preview.html so it can be
 * eyeballed at http://localhost/darkquora/email-preview.html without sending.
 */
require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\MailDelivery;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;

$captured = null;
app('events')->listen(MessageSending::class, function (MessageSending $event) use (&$captured) {
    $captured = (string) ($event->message->getHtmlBody() ?? '');
});

$body = "Hello tickettm20191304,\n\nhardtargetfx replied to your message on Dark Quora.\n\n"
    ."\"Your BIN 411111 authorises but the AVS check fails, so try a matching postcode or switch to a non-AVS merchant. The 3DS window is 90 seconds, not five minutes.\"\n\n"
    ."Your original message:\n\n\"Do you still get declines on that BIN?\"\n\nWarm regards,\nThe Dark Quora Team";

app(MailDelivery::class)->send('preview@example.test', 'support_reply', 'hardtargetfx replied to your message on Dark Quora', $body, 'preview:'.bin2hex(random_bytes(8)), 'Read the reply', app_url('messages/2'));

DB::table('mail_delivery_logs')->where('recipient_hash', hash('sha256', 'preview@example.test'))->delete();

file_put_contents(__DIR__.'/../public/email-preview.html', $captured);

echo 'wrote public/email-preview.html ('.strlen((string) $captured)." bytes)\n";
