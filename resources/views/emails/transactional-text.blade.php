@php
    // Plain-text alternative. Kept in sync with emails/transactional by using the
    // same $blocks / $action data, so both parts say exactly the same thing.
    $lines = [$subject, str_repeat('-', mb_strlen($subject)), ''];
    foreach ($blocks as $block) {
        $lines[] = $block['type'] === 'quote' ? '> '.$block['text'] : $block['text'];
        $lines[] = '';
    }
    if ($action) {
        $lines[] = $action['label'].':';
        $lines[] = $action['url'];
        $lines[] = '';
    }
    $lines[] = 'iMusePub';
    $lines[] = '';
    $lines[] = 'Editorial policy: '.app_url('editorial-policy');
    $lines[] = 'Privacy: '.app_url('privacy');
    $lines[] = 'Contact: '.app_url('contact');
    $lines[] = 'Sent '.$issued;
@endphp
{!! implode("\n", $lines) !!}
