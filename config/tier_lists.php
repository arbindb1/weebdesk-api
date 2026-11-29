<?php

return [
    'tiers' => ['S', 'A', 'B', 'C', 'D', 'F'],

    'per_page' => 20,

    // How many of the newest tier lists are considered when sorting by "hot".
    'hot_candidate_pool' => 200,

    // Reference instant hot-score decay is measured from (2020-01-01 UTC).
    'hot_epoch' => 1577836800,
];
