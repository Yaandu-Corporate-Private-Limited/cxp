<?php

return [
    'rule_profile' => env('AI_RULE_PROFILE', 'healthcare'),
    'local_writing_enabled' => env('AI_LOCAL_WRITING_ENABLED', false),
    'enabled' => env('FEEDBACK_AI_ENABLED', true),
    'use_service' => env('FEEDBACK_AI_USE_SERVICE', true),
    'automatic_casework' => env('FEEDBACK_AI_AUTOMATIC_CASEWORK', true),
    'confidence_threshold' => 0.7,
    'sources' => ['direct', 'qr', 'widget', 'manual', 'telephone', 'webhook'],
    'sentiments' => ['unclassified', 'positive', 'neutral', 'negative', 'mixed'],
    'priorities' => ['normal', 'high', 'urgent'],
    'flags' => ['critical_safety', 'sensitive_redacted', 'untrusted_instructions'],
];
