<?php

return [
    // Two-factor authentication (TOTP app + recovery codes) for every admin account. Keep on in production.
    'require_2fa' => (bool) env('FP_REQUIRE_2FA', true),

    // production: http → https and www → APP_URL host with a 301, like the WordPress site (App\Http\Middleware\CanonicalHost)
    'canonical_redirect' => (bool) env('FP_CANONICAL_REDIRECT', true),

    // "Nu sunt robot" on the site forms (App\Support\HumanCheck): how hard the browser's small puzzle is (average half of it)
    'human_check_max' => (int) env('FP_HUMAN_CHECK_MAX', 60000),
];
