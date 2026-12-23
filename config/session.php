<?php

return [

    'driver' => env('SESSION_DRIVER', 'file'),

    // Plain data, never PHP objects.
    'serialization' => 'json',

];
