<?php

return [

    /*
     * "log" writes messages to the log (development). "ippanel" sends real SMS through IPPanel.
     */
    'driver' => env('SMS_DRIVER', 'log'),

    'ippanel' => [
        'base_url' => env('IPPANEL_BASE_URL', 'https://edge.ippanel.com/v1'),
        'api_key' => env('IPPANEL_API_KEY'),
        'from_number' => env('IPPANEL_FROM_NUMBER'),

        // Pattern codes created and approved in the IPPanel panel.
        'patterns' => [
            'otp' => env('IPPANEL_PATTERN_OTP'),
            'welcome' => env('IPPANEL_PATTERN_WELCOME'),
        ],
    ],

    // Text used by the log driver only.
    'log_templates' => [
        'otp' => 'کد ورود شما به CUTZONE: {code}',
        'welcome' => '{name} عزیز، به CUTZONE خوش آمدید.',
    ],

];
