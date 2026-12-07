<?php

use App\Support\PhoneNumber;

return [

    /*
     * Phone numbers that can sign in to the platform admin panel (comma separated in .env).
     * Example: ADMIN_PHONES=09120000000
     */
    'admin_phones' => array_values(array_filter(array_map(
        fn (string $phone) => PhoneNumber::normalize(trim($phone)),
        explode(',', (string) env('ADMIN_PHONES', '')),
    ))),

];
