<?php

use Modules\Core\Services\Sms\Drivers\MeliPayamakDriver;

return [
    /*
    |--------------------------------------------------------------------------
    | SMS provider adapters
    |--------------------------------------------------------------------------
    |
    | Add another provider by implementing SmsGateway and registering its
    | adapter and required credential keys here. Provider credentials are
    | stored encrypted in the Core settings table, not in source control.
    |
    */
    'providers' => [
        'melipayamak' => [
            'label' => 'ملی پیامک',
            'driver' => MeliPayamakDriver::class,
            'required_credentials' => ['username', 'password'],
        ],
    ],

    'otp' => [
        'length' => 6,
        'expires_seconds' => 120,
        'max_attempts' => 5,
        'request_cooldown_seconds' => 60,
        'daily_request_limit' => 5,
    ],
];
