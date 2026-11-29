<?php

return [
    'feedback_webhook' => [
        'secret' => env('FEEDBACK_WEBHOOK_SECRET'),
        'branch_id' => (int) env('FEEDBACK_WEBHOOK_BRANCH_ID', 0),
        'clock_skew_seconds' => 300,
    ],
];
