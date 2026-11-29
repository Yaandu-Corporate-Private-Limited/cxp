<?php

return [
    'metrics' => [
        'feedback_received' => ['Feedback received', 'feedback', 'Unexpired feedback received in this period.'],
        'feedback_new' => ['Feedback awaiting triage', 'feedback', 'Feedback currently marked new.'],
        'cases_open' => ['Open cases', 'case', 'Cases created in this period that are currently open.'],
        'tickets_open' => ['Open tickets', 'ticket', 'Tickets that are not yet resolved.'],
        'tickets_unassigned' => ['Unassigned tickets', 'ticket', 'Unresolved tickets without an assignee.'],
        'tickets_verification' => ['Awaiting verification', 'ticket', 'Tickets currently awaiting internal verification.'],
        'tickets_overdue' => ['Tickets with breached deadlines', 'ticket', 'Unresolved tickets with at least one running SLA timer at or past its deadline. Each ticket counts once.'],
        'response_review' => ['Responses ready for my review', 'case', 'Cases with a response awaiting a review you can make independently. Each case counts once.'],
        'validation_eligible' => ['Cases offered validation', 'validation', 'Latest case validation offered in this period. Expired and superseded invitations are excluded.'],
        'validation_decided' => ['Customer decisions received', 'validation', 'Latest eligible validations confirmed or rejected by a customer.'],
        'validation_confirmed' => ['Confirmed resolutions', 'validation', 'Latest eligible validations confirmed by the customer.'],
        'validation_rejected' => ['Reopening requests', 'validation', 'Latest eligible validations rejected by the customer.'],
        'validation_unverified' => ['Closed without confirmation', 'validation', 'Latest eligible validations closed without a customer decision.'],
        'validation_rated' => ['Rated responses', 'validation', 'Latest eligible customer decisions with an explicit 1–5 rating.'],
    ],
    'actions' => ['feedback_new', 'tickets_unassigned', 'tickets_verification', 'tickets_overdue', 'response_review', 'validation_rejected'],
    'scheduled_email_enabled' => env('SCHEDULED_REPORT_EMAIL_ENABLED', false),
    'export_limit' => 10000,
];
