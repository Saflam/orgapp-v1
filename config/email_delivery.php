<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Application Email Delivery Mode
    |--------------------------------------------------------------------------
    |
    | normal: deliver to all intended recipients.
    | testing: deliver OTP emails and messages addressed to the test allowlist.
    | disabled: suppress all application email, including OTP.
    |
    */
    'mode' => env('EMAIL_DELIVERY_MODE', 'normal'),

    /*
    |--------------------------------------------------------------------------
    | Test Recipient Allowlist
    |--------------------------------------------------------------------------
    |
    | Comma-separated addresses are parsed in EmailDeliveryPolicy. These
    | addresses receive non-OTP emails while mode is "testing".
    |
    */
    'test_recipients' => array_filter(array_map(
        'trim',
        explode(',', (string) env('EMAIL_TEST_RECIPIENTS', '')),
    )),
];
