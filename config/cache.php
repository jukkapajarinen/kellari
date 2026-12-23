<?php

return [

    'default' => env('CACHE_DRIVER', 'file'),

    // Never turn cached data back into PHP objects.
    'serializable_classes' => false,

];
