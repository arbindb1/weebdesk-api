<?php

return [
    // Anime pool the daily pick is drawn from.
    'pool' => 'is_top',

    // Clue stages are revealed one per wrong guess; this is also the guess limit.
    'max_guesses' => 6,

    // Guesses that must be used before each R2 media clue is unlocked.
    'media_unlocks' => [
        'audio_1s' => 1,
        'audio_2s' => 2,
        'audio_4s' => 3,
        'frame_url' => 4,
        'silhouette_url' => 5,
    ],
];
