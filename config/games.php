<?php

return [
    'imposter' => [
        'limits' => [
            // Rooms one visitor (address) may create per hour from the website; a party behind one router shares it.
            'rooms_per_hour' => (int) env('IMPOSTER_ROOMS_PER_HOUR', 20),
            // Wrong passwords one room takes per minute from every visitor together; then it refuses all passwords for the rest of the minute.
            'wrong_passwords_per_minute' => (int) env('IMPOSTER_WRONG_PASSWORDS_PER_MINUTE', 10),
        ],
    ],
];
