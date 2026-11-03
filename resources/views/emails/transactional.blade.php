<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="supported-color-schemes" content="dark">
<title>{{ $subject }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400..700&display=swap">
<!--[if mso]><style>body,table,td,a{font-family:'Courier New',Courier,monospace !important;}</style><![endif]-->
<style>
    /* Clients that support media queries get a tighter card; everyone else keeps the table. */
    @media (max-width:600px){
        .dq-pad{padding-left:18px !important;padding-right:18px !important}
        .dq-h1{font-size:20px !important}
        .dq-action a{display:block !important}
    }
    a{text-decoration:none}
</style>
</head>
<body style="margin:0;padding:0;background:#050806;color:#cfdcd4;font-family:'JetBrains Mono','Courier New',Courier,monospace;font-size:15px;line-height:1.75;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#050806;font-size:1px;">{{ $preheader }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#050806;">
<tr><td align="center" style="padding:26px 12px;">
    <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#0a1310;border:1px solid #1d3a2a;border-radius:14px;">

        <tr><td style="height:3px;border-radius:14px 14px 0 0;background:#35f58a;font-size:0;line-height:0;">&nbsp;</td></tr>

        <tr><td class="dq-pad" style="padding:20px 26px 4px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
                <td style="font-size:17px;font-weight:700;color:#f4faf6;letter-spacing:.02em;">Dark <span style="color:#35f58a;">Quora</span></td>
                <td align="right" style="font-size:11px;color:#8b9a92;letter-spacing:.16em;text-transform:uppercase;white-space:nowrap;">{{ $eyebrow }}</td>
            </tr></table>
        </td></tr>

        <tr><td class="dq-pad" style="padding:14px 26px 2px;">
            <h1 class="dq-h1" style="margin:0 0 20px;padding-bottom:16px;border-bottom:1px solid #16281f;font-size:22px;line-height:1.34;font-weight:700;color:#f4faf6;">{{ $subject }}</h1>

            @foreach($blocks as $block)
                @if($block['type'] === 'quote')
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;"><tr>
                        <td style="padding:13px 16px;background:#071009;border-left:3px solid #2f8f5f;border-radius:0 8px 8px 0;color:#d6e4dc;">{{ $block['text'] }}</td>
                    </tr></table>
                @elseif($block['type'] === 'link')
                    <p style="margin:0 0 18px;word-break:break-all;"><a href="{{ $block['text'] }}" style="color:#39e59a;text-decoration:underline;">{{ $block['text'] }}</a></p>
                @else
                    <p style="margin:0 0 18px;color:#cfdcd4;white-space:pre-line;">{{ $block['text'] }}</p>
                @endif
            @endforeach

            @if($action)
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 20px;"><tr>
                    <td class="dq-action" align="center" style="border-radius:10px;background:#35f58a;">
                        <a href="{{ $action['url'] }}" style="display:inline-block;padding:14px 28px;font-size:15px;font-weight:700;color:#00180b;letter-spacing:.01em;">{{ $action['label'] }} &rarr;</a>
                    </td>
                </tr></table>
                <p style="margin:0 0 5px;color:#8b9a92;font-size:12px;">If the button does not work, paste this into your browser:</p>
                <p style="margin:0;word-break:break-all;font-size:12px;"><a href="{{ $action['url'] }}" style="color:#39e59a;text-decoration:underline;">{{ $action['url'] }}</a></p>
            @endif
        </td></tr>

        <tr><td class="dq-pad" style="padding:18px 26px 22px;border-top:1px solid #16281f;color:#9aa89f;font-size:12.5px;line-height:1.68;">
            <p style="margin:0 0 10px;">You are receiving this because you have a Dark Quora account. Replies to this address reach a person, not a bot.</p>
            <p style="margin:0 0 10px;"><a href="{{ app_url('editorial-policy') }}" style="color:#8fd8b6;text-decoration:underline;">Editorial policy</a> &nbsp;·&nbsp; <a href="{{ app_url('privacy') }}" style="color:#8fd8b6;text-decoration:underline;">Privacy</a> &nbsp;·&nbsp; <a href="{{ app_url('terms') }}" style="color:#8fd8b6;text-decoration:underline;">Terms</a> &nbsp;·&nbsp; <a href="{{ app_url('contact') }}" style="color:#8fd8b6;text-decoration:underline;">Contact</a></p>
            <p style="margin:0;color:#84928a;">&copy; {{ date('Y') }} Dark Quora &nbsp;·&nbsp; <a href="mailto:{{ $contactEmail }}" style="color:#8fd8b6;text-decoration:underline;">{{ $contactEmail }}</a></p>
        </td></tr>
    </table>
    <p style="margin:14px 0 0;color:#84928a;font-size:12px;">Dark Quora · sent {{ $issued }}</p>
</td></tr>
</table>
</body>
</html>
