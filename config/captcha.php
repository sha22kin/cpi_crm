<?php

// Login captcha (mews/captcha). Only the "login" style is served: see routes/web.php.
return [
    // Emergency switch: CAPTCHA_DISABLE=true in .env (then: php artisan config:cache).
    'disable' => env('CAPTCHA_DISABLE', false),

    // Look-alikes (0/o, 1/i/l, 5/s, v/w ...) are left out so the picture stays readable.
    'characters' => ['2', '3', '4', '6', '7', '8', '9', 'a', 'b', 'c', 'd', 'e', 'f', 'h', 'k', 'm', 'n', 'p', 'r', 't', 'x', 'y'],

    'login' => [
        'length' => 5,
        'width' => 190,
        'height' => 48,
        'quality' => 90,
        'lines' => 4,
        'angle' => 12,
        'bgImage' => false,
        'bgColor' => '#eef6f8',
        'fontColors' => ['#101c34', '#0b7f7d', '#2f4f9e', '#8a3b4a'],
        'sensitive' => false,
        'math' => false,
        'expire' => 300, // seconds
        'encrypt' => false,
    ],
];
