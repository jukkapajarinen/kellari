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

    'providers' => [
        'linux' => [
            'driver' => 'linux',
        ],
    ],

];
