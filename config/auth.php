<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    |
    | There are no accounts in the app: people log in with their Linux user on
    | this machine. See App\Auth\LinuxUserProvider, and the "login" section of
    | config/kellari.php for who is let in.
    |
    */

    'defaults' => [
        'guard' => 'web',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'linux',
        ],
    ],

    // A failed login takes at least this many microseconds. More than PAM's own
    // delay, so the time doesn't tell what was wrong.
    'timebox_duration' => 3_000_000,

    'providers' => [
        'linux' => [
            'driver' => 'linux',
        ],
    ],

];
