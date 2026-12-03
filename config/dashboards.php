<?php

return [
    'executive_management' => ['Executive management', ['feedback_received', 'feedback_critical', 'cases_open', 'tickets_overdue', 'validation_confirmed', 'cases_reopened', 'positive_recognitions']],
    'branch_manager' => ['Branch management', ['feedback_critical', 'cases_open', 'tickets_unassigned', 'tickets_overdue', 'response_review', 'validation_pending', 'recurring_complaints']],
    'customer_experience_manager' => ['Customer experience', ['feedback_new', 'feedback_unclassified', 'feedback_negative', 'cases_open', 'validation_pending', 'validation_rejected']],
    'department_head' => ['Department management', ['tickets_open', 'tickets_unassigned', 'tickets_overdue', 'tickets_verification', 'feedback_negative']],
    'department_executive' => ['Department executive', ['tickets_open', 'tickets_overdue', 'tickets_verification']],
    'quality_assurance_manager' => ['Quality assurance', ['tickets_verification', 'tickets_overdue', 'feedback_critical', 'corrective_pending']],
];
