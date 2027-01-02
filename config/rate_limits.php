<?php

// Requests per minute for the named limiters in AppServiceProvider.
return [
    'arcade' => [
        'per_guest' => (int) env('RATE_LIMIT_ARCADE_PER_GUEST', 120),
        'per_ip' => (int) env('RATE_LIMIT_ARCADE_PER_IP', 600),
    ],

    // Multiplayer and pass-and-play, per player. Per IP is this times players_per_ip.
    'game' => [
        'auth' => (int) env('RATE_LIMIT_GAME_AUTH', 60),
        'lobby' => (int) env('RATE_LIMIT_GAME_LOBBY', 30),
        'play' => (int) env('RATE_LIMIT_GAME_PLAY', 90),
        'poll' => (int) env('RATE_LIMIT_GAME_POLL', 120),
        'complete' => (int) env('RATE_LIMIT_GAME_COMPLETE', 20),
        'players_per_ip' => (int) env('RATE_LIMIT_GAME_PLAYERS_PER_IP', 10),
    ],

    // Login and register, per minute: per email + IP, and a wider per-IP cap.
    'auth' => [
        'per_account' => (int) env('RATE_LIMIT_AUTH_PER_ACCOUNT', 5),
        'per_ip' => (int) env('RATE_LIMIT_AUTH_PER_IP', 30),
    ],

    'community' => [
        'per_minute' => (int) env('RATE_LIMIT_COMMUNITY', 120),
    ],
];
