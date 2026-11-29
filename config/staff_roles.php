<?php

return [
    'system_administrator' => ['scope' => 'installation', 'permissions' => ['structure.view']],
    'organisation_administrator' => ['scope' => 'installation', 'permissions' => ['organisation.manage', 'structure.view', 'structure.export', 'branch.edit', 'department.edit', 'feedback.view', 'feedback.triage', 'feedback.contact', 'feedback.intake', 'feedback.channels']],
    'executive_management' => ['scope' => 'installation', 'permissions' => ['structure.view']],
    'branch_manager' => ['scope' => 'branch', 'permissions' => ['structure.view', 'structure.export', 'branch.edit', 'department.edit', 'feedback.view', 'feedback.triage', 'feedback.contact', 'feedback.intake', 'feedback.channels']],
    'customer_experience_manager' => ['scope' => 'branch', 'permissions' => ['structure.view', 'feedback.view', 'feedback.triage', 'feedback.contact', 'feedback.intake', 'feedback.channels']],
    'quality_assurance_manager' => ['scope' => 'department', 'permissions' => ['structure.view', 'feedback.view']],
    'department_head' => ['scope' => 'department', 'permissions' => ['structure.view', 'feedback.view', 'feedback.triage', 'feedback.intake']],
    'department_supervisor' => ['scope' => 'department', 'permissions' => ['structure.view', 'feedback.view', 'feedback.triage', 'feedback.intake']],
    'department_executive' => ['scope' => 'department', 'permissions' => ['structure.view', 'feedback.view']],
    'response_approver' => ['scope' => 'department', 'permissions' => ['structure.view']],
    'auditor' => ['scope' => 'branch', 'permissions' => ['structure.view', 'structure.export']],
];
