<?php

return [

    // ANAF public register of economic operators (no key); the path changes when ANAF publishes a new version
    'anaf' => [
        'endpoint' => env('ANAF_ENDPOINT', 'https://webservicesp.anaf.ro/api/PlatitorTvaRest/v9/tva'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // VITIM AI panel (ai.vitim.ro): hourly signal and SEO fixes for what a page lacks. Without the code it does nothing.
    'vitim' => [
        'code' => env('VITIM_CONNECTION_CODE'),
        'remote_fixes' => env('VITIM_REMOTE_FIXES', true),
        // public pages whose HTML is never touched: the tablet app and the signed links that show a firm's or a person's data
        'except' => ['tableta', 'tableta/*', 'prospectare/*', 'dezabonare', 'admin-files/*', 'cariera/*', 'formular/*', 'asistent/*'],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
