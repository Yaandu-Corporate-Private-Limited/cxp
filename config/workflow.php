<?php

return [
    'milestones' => [
        'acknowledgement' => 120,
        'first_response' => 240,
        'investigation' => 480,
        'containment' => 480,
        'corrective_action' => 960,
        'internal_resolution' => 1440,
        'customer_follow_up' => 480,
    ],
    // Published policies may select these paths and tighten the guard on each.
    'edges' => [
        'open:acknowledged' => 'work',
        'open:in_progress' => 'work',
        'acknowledged:in_progress' => 'work',
        'in_progress:action_in_progress' => 'work',
        'in_progress:pending_verification' => 'work',
        'action_in_progress:pending_verification' => 'work',
        'pending_verification:in_progress' => 'verify',
        'pending_verification:resolved' => 'verify',
        'resolved:in_progress' => 'verify',
    ],
    'templates' => [
        'recognition_approved' => 'You received approved recognition. View it in the Recognition workspace.',
        'scheduled_report' => 'A scheduled report is ready. Open the scheduled reports workspace.',
        'sla_reminder' => 'A ticket milestone is approaching its deadline.',
        'sla_breached' => 'A ticket milestone has breached its deadline.',
        'verification_requested' => 'A ticket is awaiting verification.',
        'sla_exception_requested' => 'A ticket deadline exception is awaiting independent review.',
        'sla_exception_decided' => 'A ticket deadline exception decision was recorded.',
        'verification_decided' => 'A ticket verification decision was recorded.',
    ],
];
