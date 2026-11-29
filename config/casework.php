<?php

return [
    'priorities' => ['low', 'normal', 'high', 'urgent'],
    'ticket_statuses' => ['open', 'in_progress', 'pending_verification', 'resolved'],
    'evidence_scanner_enabled' => env('CASEWORK_EVIDENCE_SCANNER', false),
];
