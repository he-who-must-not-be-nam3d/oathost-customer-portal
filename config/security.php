<?php

return [
    'content_security_policy_enabled' => env(
        'CONTENT_SECURITY_POLICY_ENABLED',
        ! in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    ),
];
