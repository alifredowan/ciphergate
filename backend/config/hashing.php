<?php

return [
    'driver' => env('HASH_DRIVER', 'argon2id'),
    'argon' => ['memory' => 65536, 'threads' => 1, 'time' => 4],
    'rehash_on_login' => true,
];
