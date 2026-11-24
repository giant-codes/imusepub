<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    // Switch provider by pasting TRANSACTIONAL_MAIL_* and setting MAIL_MAILER=transactional.
    // With MAIL_MAILER unset, a configured transactional host wins over the log fallback.
    'default' => env('MAIL_MAILER')
        ?: (env('TRANSACTIONAL_MAIL_HOST') ? 'transactional' : 'log'),
    'use_env_settings' => env('MAIL_USE_ENV_SETTINGS', false),
    'reply_to' => env('MAIL_REPLY_TO_ADDRESS'),

    /*
    | A transactional provider (Postmark/SES/Resend/Mailgun/smtp) is described here as
    | one block so switching provider is a config change, not a code change. When the
    | host is set it is preferred over the legacy database mail settings.
    */
    'transactional' => [
        'host' => env('TRANSACTIONAL_MAIL_HOST'),
        'port' => (int) env('TRANSACTIONAL_MAIL_PORT', 587),
        'username' => env('TRANSACTIONAL_MAIL_USERNAME'),
        'password' => env('TRANSACTIONAL_MAIL_PASSWORD'),
        // Accept either TRANSACTIONAL_MAIL_SCHEME (smtp|smtps) or the more familiar
        // TRANSACTIONAL_MAIL_ENCRYPTION (tls|ssl) and derive the scheme from it.
        'scheme' => env('TRANSACTIONAL_MAIL_SCHEME')
            ?: (env('TRANSACTIONAL_MAIL_ENCRYPTION') === 'ssl' ? 'smtps' : 'smtp'),
        'timeout' => (int) env('TRANSACTIONAL_MAIL_TIMEOUT', 10),
        'from_address' => env('TRANSACTIONAL_MAIL_FROM_ADDRESS', env('MAIL_FROM_ADDRESS')),
        'from_name' => env('TRANSACTIONAL_MAIL_FROM_NAME', env('MAIL_FROM_NAME')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        // §1.1: the one-step provider switch. Paste the TRANSACTIONAL_MAIL_* credentials and
        // set MAIL_MAILER=transactional — no code change. Preferred automatically when a host
        // is present and MAIL_MAILER is left on its default.
        'transactional' => [
            'transport' => 'smtp',
            // NOTE: use env() directly here, NOT config('mail.transactional.*') — a config()
            // call inside the config file it belongs to resolves against the not-yet-set
            // `mail` key on the first load, so it silently returns null.
            'scheme' => env('TRANSACTIONAL_MAIL_SCHEME')
                ?: (env('TRANSACTIONAL_MAIL_ENCRYPTION') === 'ssl' ? 'smtps' : 'smtp'),
            'host' => env('TRANSACTIONAL_MAIL_HOST'),
            'port' => (int) env('TRANSACTIONAL_MAIL_PORT', 587),
            'username' => env('TRANSACTIONAL_MAIL_USERNAME'),
            'password' => env('TRANSACTIONAL_MAIL_PASSWORD'),
            'timeout' => (int) env('TRANSACTIONAL_MAIL_TIMEOUT', 10),
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        // The transactional block wins when it is configured, so switching provider needs the
        // credentials only — not a second edit to the sender.
        'address' => env('TRANSACTIONAL_MAIL_FROM_ADDRESS', env('MAIL_FROM_ADDRESS', 'hello@example.com')),
        'name' => env('TRANSACTIONAL_MAIL_FROM_NAME', env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel'))),
    ],

];
