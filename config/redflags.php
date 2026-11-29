<?php

return [
    // Weight each tag adds to a character's red-flag score.
    'weights' => [
        'yandere' => 40,
        'manipulative' => 30,
        'violent' => 25,
        'stalker' => 30,
        'obsessive' => 20,
        'pathological_liar' => 20,
        'sadistic' => 35,
        'betrayer' => 25,
        'jealous' => 10,
        'reckless' => 10,
    ],

    // Keywords (lowercase) in a character bio that produce a tag.
    'keywords' => [
        'yandere' => ['yandere'],
        'manipulative' => ['manipulat', 'scheming', 'deceiv'],
        'violent' => ['violent', 'murder', 'kills', 'killer', 'brutal'],
        'stalker' => ['stalk'],
        'obsessive' => ['obsess', 'possessive'],
        'pathological_liar' => ['liar', 'lies to'],
        'sadistic' => ['sadis', 'tortur'],
        'betrayer' => ['betray', 'traitor'],
        'jealous' => ['jealous'],
        'reckless' => ['reckless', 'impulsive'],
    ],

    // Minimum score => verdict label.
    'verdicts' => [
        80 => 'Run',
        50 => 'Major red flags',
        20 => 'Some red flags',
        0 => 'Green flag',
    ],

    'characters_per_scan' => 5,

    /*
     * Archetypes matched against the scan's summed tag weights by cosine similarity;
     * ties go to the lowest id. Trait keys must be tags from `weights`. No two trait
     * vectors may point in the same direction, or one archetype becomes unreachable.
     */
    'archetypes' => [
        ['id' => 1, 'title' => 'Certified Yandere Magnet', 'badge_color' => '#E11D48', 'traits' => ['yandere' => 1.0, 'obsessive' => 0.5, 'stalker' => 0.3],
            'roast_copy' => 'Your love language is a locked basement door. Every pick here would delete your contacts list "for you".'],
        ['id' => 2, 'title' => 'Puppet Master Fan Club', 'badge_color' => '#7C3AED', 'traits' => ['manipulative' => 1.0],
            'roast_copy' => 'You keep choosing people who play 4D chess with your feelings. You are not even on the board.'],
        ['id' => 3, 'title' => 'Chaos Gremlin Collector', 'badge_color' => '#F59E0B', 'traits' => ['reckless' => 1.0],
            'roast_copy' => 'No plan, no brakes, no survivors. Your type thinks "consequences" is a filler arc.'],
        ['id' => 4, 'title' => 'Walking Crime Scene', 'badge_color' => '#B91C1C', 'traits' => ['violent' => 1.0],
            'roast_copy' => 'Your dates come with a body count and a soundtrack. Somebody call the cleanup crew.'],
        ['id' => 5, 'title' => 'Professional Shadow', 'badge_color' => '#334155', 'traits' => ['stalker' => 1.0],
            'roast_copy' => 'They already know your schedule, your coffee order and your Wi-Fi password. You never told them any of it.'],
        ['id' => 6, 'title' => 'Clingy Era', 'badge_color' => '#DB2777', 'traits' => ['obsessive' => 1.0],
            'roast_copy' => 'Forty texts, zero replies, still typing. Your picks treat "space" as a personal attack.'],
        ['id' => 7, 'title' => 'Lie Detector Broken', 'badge_color' => '#0EA5E9', 'traits' => ['pathological_liar' => 1.0],
            'roast_copy' => 'Every word out of their mouth is fan fiction, and you keep subscribing for more chapters.'],
        ['id' => 8, 'title' => 'Pain Enjoyer', 'badge_color' => '#991B1B', 'traits' => ['sadistic' => 1.0],
            'roast_copy' => 'You like them a little cruel. Okay, a lot cruel. They are smiling because you are suffering.'],
        ['id' => 9, 'title' => 'Trust Issues Speedrun', 'badge_color' => '#475569', 'traits' => ['betrayer' => 1.0],
            'roast_copy' => 'Any% backstab, world record pace. You will be the twist in their villain reveal.'],
        ['id' => 10, 'title' => 'Green-Eyed Monster', 'badge_color' => '#16A34A', 'traits' => ['jealous' => 1.0],
            'roast_copy' => 'You said hi to a barista and now there is a war council. Your picks are jealous of your own shadow.'],
        ['id' => 11, 'title' => 'Knife Behind the Smile', 'badge_color' => '#BE123C', 'traits' => ['yandere' => 1.0],
            'roast_copy' => 'Sweet, devoted, adorable, and holding a kitchen knife just out of frame.'],
        ['id' => 12, 'title' => 'Gaslight Gatekeep Champion', 'badge_color' => '#9333EA', 'traits' => ['manipulative' => 1.0, 'pathological_liar' => 1.0],
            'roast_copy' => 'That never happened, you are overreacting, and also it was your fault. Your picks wrote the manual.'],
        ['id' => 13, 'title' => 'Villain Arc Enthusiast', 'badge_color' => '#7F1D1D', 'traits' => ['violent' => 1.0, 'sadistic' => 1.0],
            'roast_copy' => 'You skipped the redemption arc and went straight for the final boss. Twice.'],
        ['id' => 14, 'title' => 'Backstabber Brigade', 'badge_color' => '#64748B', 'traits' => ['betrayer' => 1.0, 'manipulative' => 0.6],
            'roast_copy' => 'They will hug you, then check if the knife went in clean. Loyalty is a foreign concept here.'],
        ['id' => 15, 'title' => 'Obsession Department', 'badge_color' => '#C026D3', 'traits' => ['stalker' => 1.0, 'obsessive' => 1.0],
            'roast_copy' => 'There is a wall of your photos connected with red string somewhere. You are the conspiracy.'],
        ['id' => 16, 'title' => 'Jealous Rage Machine', 'badge_color' => '#DC2626', 'traits' => ['jealous' => 1.0, 'violent' => 0.8],
            'roast_copy' => 'Look at someone else for one second and a building collapses. Romantic? No. Structural damage.'],
        ['id' => 17, 'title' => 'Reckless Romantic', 'badge_color' => '#EA580C', 'traits' => ['reckless' => 1.0, 'jealous' => 0.6],
            'roast_copy' => 'They would crash a wedding, steal a motorcycle and call it a love confession. Insurance does not cover this.'],
        ['id' => 18, 'title' => 'Smiling Snake', 'badge_color' => '#15803D', 'traits' => ['manipulative' => 1.0, 'betrayer' => 1.0, 'pathological_liar' => 0.5],
            'roast_copy' => 'Charming, helpful, always there for you, right up until the season finale.'],
        ['id' => 19, 'title' => 'Horror Movie Ex', 'badge_color' => '#9F1239', 'traits' => ['yandere' => 1.0, 'violent' => 1.0],
            'roast_copy' => 'The breakup scene is in the trailer, and it is rated R. Lock your doors.'],
        ['id' => 20, 'title' => 'Emotional Damage Dealer', 'badge_color' => '#6D28D9', 'traits' => ['sadistic' => 1.0, 'manipulative' => 0.7],
            'roast_copy' => 'They do not hit hard, they hit precisely. Your therapist needs a therapist after this lineup.'],
        ['id' => 21, 'title' => 'Possessive Partner Pack', 'badge_color' => '#BE185D', 'traits' => ['obsessive' => 1.0, 'jealous' => 1.0],
            'roast_copy' => 'Mine. Mine. Also mine. Your picks would put a GPS tracker on your houseplant.'],
        ['id' => 22, 'title' => 'Two-Faced Liar', 'badge_color' => '#0369A1', 'traits' => ['pathological_liar' => 1.0, 'betrayer' => 0.7],
            'roast_copy' => 'One face for you, one for the group chat that is roasting you right now.'],
        ['id' => 23, 'title' => 'Unhinged Speedrunner', 'badge_color' => '#C2410C', 'traits' => ['reckless' => 1.0, 'violent' => 1.0],
            'roast_copy' => 'Violence first, questions never. Your type treats every problem like a boss fight.'],
        ['id' => 24, 'title' => 'Final Boss Energy', 'badge_color' => '#450A0A', 'traits' => ['sadistic' => 1.0, 'violent' => 0.6, 'manipulative' => 0.6],
            'roast_copy' => 'Cape, monologue, evil laugh. You did not pick a partner, you picked an ending.'],
        ['id' => 25, 'title' => 'Stalker With a Knife', 'badge_color' => '#881337', 'traits' => ['stalker' => 1.0, 'yandere' => 0.8, 'violent' => 0.5],
            'roast_copy' => 'They are outside. They have been outside for a while. Do not open the door.'],
        ['id' => 26, 'title' => 'Red Flag Museum', 'badge_color' => '#EF4444', 'traits' => [
            'yandere' => 1.0, 'manipulative' => 1.0, 'violent' => 1.0, 'stalker' => 1.0, 'obsessive' => 1.0,
            'pathological_liar' => 1.0, 'sadistic' => 1.0, 'betrayer' => 1.0, 'jealous' => 1.0, 'reckless' => 1.0,
        ], 'roast_copy' => 'Every flag in the catalog, displayed proudly. Admission is free, leaving is not.'],
    ],

    // Returned when the scan has no red-flag tags at all.
    'fallback_archetype' => [
        'id' => 0,
        'title' => 'Certified Green Flag',
        'badge_color' => '#22C55E',
        'traits' => [],
        'roast_copy' => 'Healthy, stable, communicates feelings. Honestly suspicious. Are you sure you watch anime?',
    ],
];
