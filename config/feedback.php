<?php

return [
    // Installation-wide single-choice questions with stable IDs and English and Tamil labels.
    'questions' => [],
    'attachments_enabled' => env('FEEDBACK_ATTACHMENTS_ENABLED', false),
    'intake_otp_enabled' => env('FEEDBACK_INTAKE_OTP_ENABLED', false),
    'consent_version' => 'feedback-v1',
    'retention_days' => [
        'direct' => 180,
        'qr' => 180,
        'widget' => 180,
        'manual' => 180,
        'webhook' => 180,
        'telephone' => 180,
        'google_fixture' => 7,
    ],
    'synthetic_google_enabled' => false,
    'statuses' => ['new', 'reviewed', 'dismissed'],
    'sentiments' => ['unclassified', 'positive', 'neutral', 'negative', 'mixed'],
    'priorities' => ['low', 'normal', 'high', 'urgent'],
];
