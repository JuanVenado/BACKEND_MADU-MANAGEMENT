<?php

return [
    'mailer' => env('RECOVERY_MAILER', 'smtp'),
    'twilio' => [
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'sms_from' => env('TWILIO_SMS_FROM'),
        'voice_from' => env('TWILIO_VOICE_FROM'),
    ],
];
