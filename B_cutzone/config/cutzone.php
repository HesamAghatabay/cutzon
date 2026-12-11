<?php

use App\Support\PhoneNumber;

return [

    /*
     * Phone numbers that can sign in to the platform admin panel (comma separated in .env).
     * Example: ADMIN_PHONES=09120000000
     */
    /*
     * SMS code login (OTP) is switched off for now. Phone + password is used instead.
     */
    'otp_login_enabled' => (bool) env('OTP_LOGIN_ENABLED', false),

    'admin_phones' => array_values(array_filter(array_map(
        fn (string $phone) => PhoneNumber::normalize(trim($phone)),
        explode(',', (string) env('ADMIN_PHONES', '')),
    ))),

];
