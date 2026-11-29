<?php

return [
    'system_administrator' => ['scope' => 'installation', 'permissions' => ['structure.view']],
    'organisation_administrator' => ['scope' => 'installation', 'permissions' => ['organisation.manage', 'structure.view', 'structure.export', 'branch.edit', 'department.edit']],
    'executive_management' => ['scope' => 'installation', 'permissions' => ['structure.view']],
    'branch_manager' => ['scope' => 'branch', 'permissions' => ['structure.view', 'structure.export', 'branch.edit', 'department.edit']],
    'customer_experience_manager' => ['scope' => 'branch', 'permissions' => ['structure.view']],
    'quality_assurance_manager' => ['scope' => 'department', 'permissions' => ['structure.view']],
    'department_head' => ['scope' => 'department', 'permissions' => ['structure.view']],
    'department_supervisor' => ['scope' => 'department', 'permissions' => ['structure.view']],
    'department_executive' => ['scope' => 'department', 'permissions' => ['structure.view']],
    'response_approver' => ['scope' => 'department', 'permissions' => ['structure.view']],
    'auditor' => ['scope' => 'branch', 'permissions' => ['structure.view', 'structure.export']],
];
