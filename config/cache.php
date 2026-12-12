<?php

return [
    'default' => env('CACHE_STORE', 'array'),
    'stores' => ['array' => ['driver' => 'array', 'serialize' => false]],
    'prefix' => 'techstore_cache_',
];
