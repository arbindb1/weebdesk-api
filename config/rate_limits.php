<?php

// Requests per minute for the named limiters in AppServiceProvider.
return [
    'arcade' => [
        'per_guest' => (int) env('RATE_LIMIT_ARCADE_PER_GUEST', 120),
        'per_ip' => (int) env('RATE_LIMIT_ARCADE_PER_IP', 600),
    ],

    'community' => [
        'per_minute' => (int) env('RATE_LIMIT_COMMUNITY', 120),
    ],
];
