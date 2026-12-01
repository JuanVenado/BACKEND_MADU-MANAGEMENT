<?php

return [
    'mailer' => env('RECOVERY_MAILER', 'smtp'),
    'twilio' => [
        'verify_service_sid' => env('TWILIO_VERIFY_SERVICE_SID'),
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'sms_from' => env('TWILIO_SMS_FROM'),
        'voice_from' => env('TWILIO_VOICE_FROM'),
    ],
];
