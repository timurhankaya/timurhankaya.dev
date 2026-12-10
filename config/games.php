<?php

return [
    // The origin of the separate games site (no trailing slash needed).
    'host' => env('GAMES_HOST', 'https://games.timurhankaya.dev'),

    'vampire' => [
        // Turn on once the games host serves Vampir Köylü: this site then redirects every Vampire address there and
        // links there instead. Off keeps the game here; turning it back off restores that.
        'moved' => (bool) env('GAMES_VAMPIRE_MOVED', false),
    ],

    'imposter' => [
        'limits' => [
            // Rooms one visitor (address) may create per hour from the website; a party behind one router shares it.
            'rooms_per_hour' => (int) env('IMPOSTER_ROOMS_PER_HOUR', 20),
            // Wrong passwords one room takes per minute from every visitor together; then it refuses all passwords for the rest of the minute.
            'wrong_passwords_per_minute' => (int) env('IMPOSTER_WRONG_PASSWORDS_PER_MINUTE', 10),
        ],
    ],
];
