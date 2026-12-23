<?php

return [

    // Laravel's default for this disk also adds a public route to its files.
    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
        ],
    ],

];
