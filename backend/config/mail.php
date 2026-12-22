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

    'default' => env('MAIL_MAILER', 'log'),

    /*
    | With the `log` mailer, mail goes through Microsoft Graph anyway when the organisation's Graph settings are
    | complete (Beheer > Koppelingen, ADR 0047): the settings win over the server environment. A stack that
    | holds a copy of production (servertaak 0017, compose.uitgang-dicht.yaml) sets MAIL_SETTINGS_WIN=false, because its
    | copied settings must never send real mail. Only true/false: the value is read with config()->boolean().
    */
    'settings_win' => env('MAIL_SETTINGS_WIN', true),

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

        // Microsoft Graph sendMail (ADR 0019), registered in AppServiceProvider.
        'graph' => [
            'transport' => 'graph',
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
        // `?:` and not a default: compose passes an empty MAIL_FROM_ADDRESS until mail is set up, and an empty
        // From makes every send fail (also on the log mailer).
        'address' => env('MAIL_FROM_ADDRESS') ?: 'hello@example.com',
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

    /*
    | Test stack only (proefomgeving, servertaak 0003): every mail goes to this one address instead of its real
    | recipients, and Cc/Bcc are dropped (Laravel's "always to"). The test stack runs on a copy of production, so
    | invitations, order mails and invoices would otherwise reach real staff and customers. Empty = off.
    */
    'to' => env('MAIL_ALWAYS_TO') ? [
        'address' => (string) env('MAIL_ALWAYS_TO'),
        'name' => 'Proefomgeving',
    ] : null,

];
