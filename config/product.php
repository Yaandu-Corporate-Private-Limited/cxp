<?php

return [
    'edition' => env('PRODUCT_EDITION', 'enterprise'),
    'editions' => [
        'standard' => [],
        'professional' => ['report_builder', 'report_comparisons', 'scheduled_reports'],
        'enterprise' => ['report_builder', 'report_comparisons', 'scheduled_reports', 'management_assistant', 'managed_connections', 'enterprise_sso'],
    ],
    // Installation-specific boolean overrides, keyed by feature name.
    'overrides' => [],
];
