<?php

return [
    'priorities' => ['low', 'normal', 'high', 'urgent'],
    'ticket_statuses' => ['open', 'acknowledged', 'in_progress', 'action_in_progress', 'pending_verification', 'resolved'],
    'evidence_scanner_enabled' => env('CASEWORK_EVIDENCE_SCANNER', false),
];
