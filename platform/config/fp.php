<?php

return [
    // Two-factor authentication (TOTP app + recovery codes) for every admin account. Keep on in production.
    'require_2fa' => (bool) env('FP_REQUIRE_2FA', true),
];
