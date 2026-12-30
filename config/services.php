<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'whatsapp' => [
        'token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'version' => env('WHATSAPP_API_VERSION', 'v25.0'),
    ],

    'whatsapp_cloud' => [
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v26.0'),
        'template' => env('WHATSAPP_ATTENDANCE_TEMPLATE', 'attendance_alert'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
        // An approved template with two texts: the madrasa's name, then the message.
        'admission_template' => env('WHATSAPP_ADMISSION_TEMPLATE'),
        'admission_language' => env('WHATSAPP_ADMISSION_LANGUAGE', 'en'),
        // The same two texts, for the weekly and monthly attendance report of a student.
        'report_template' => env('WHATSAPP_REPORT_TEMPLATE'),
        'report_language' => env('WHATSAPP_REPORT_LANGUAGE', 'en'),
        // The same two texts, for reminders to teachers about the syllabus.
        'syllabus_template' => env('WHATSAPP_SYLLABUS_TEMPLATE'),
        'syllabus_language' => env('WHATSAPP_SYLLABUS_LANGUAGE', 'en'),
        // The same two texts, for everything else parents are told, such as the answer to a leave request.
        'notice_template' => env('WHATSAPP_NOTICE_TEMPLATE'),
        'notice_language' => env('WHATSAPP_NOTICE_LANGUAGE', 'en'),
        // For the news WhatsApp sends back: delivered, read or failed.
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
    ],

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'sms_from' => env('TWILIO_SMS_FROM'),
    ],

];
