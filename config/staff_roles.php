<?php

return [
    'system_administrator' => ['scope' => 'installation', 'permissions' => ['structure.view']],
    'organisation_administrator' => ['scope' => 'installation', 'permissions' => ['capa.view', 'capa.manage', 'capa.review', 'report.view', 'report.export', 'organisation.manage', 'structure.view', 'structure.export', 'branch.edit', 'department.edit', 'feedback.view', 'feedback.triage', 'feedback.contact', 'feedback.intake', 'feedback.channels', 'case.view', 'case.manage', 'response.review', 'response.publish', 'ticket.view', 'ticket.work', 'ticket.assign', 'ticket.verify']],
    'executive_management' => ['scope' => 'installation', 'permissions' => ['report.view', 'report.executive', 'structure.view', 'sla.escalation.4']],
    'branch_manager' => ['scope' => 'branch', 'permissions' => ['capa.view', 'capa.manage', 'capa.review', 'report.view', 'report.export', 'structure.view', 'structure.export', 'branch.edit', 'department.edit', 'feedback.view', 'feedback.triage', 'feedback.contact', 'feedback.intake', 'feedback.channels', 'case.view', 'case.manage', 'response.review', 'response.publish', 'ticket.view', 'ticket.work', 'ticket.assign', 'ticket.verify', 'sla.escalation.2']],
    'customer_experience_manager' => ['scope' => 'branch', 'permissions' => ['capa.view', 'capa.manage', 'report.view', 'structure.view', 'feedback.view', 'feedback.triage', 'feedback.contact', 'feedback.intake', 'feedback.channels', 'case.view', 'case.manage', 'ticket.view', 'ticket.work', 'ticket.assign', 'sla.escalation.3']],
    'quality_assurance_manager' => ['scope' => 'department', 'permissions' => ['capa.view', 'capa.review', 'report.view', 'structure.view', 'feedback.view', 'ticket.view', 'ticket.verify', 'sla.escalation.3']],
    'department_head' => ['scope' => 'department', 'permissions' => ['capa.view', 'capa.manage', 'report.view', 'structure.view', 'feedback.view', 'feedback.triage', 'feedback.intake', 'ticket.view', 'ticket.work', 'ticket.assign', 'ticket.verify', 'sla.escalation.1']],
    'department_supervisor' => ['scope' => 'department', 'permissions' => ['capa.view', 'report.view', 'structure.view', 'feedback.view', 'feedback.triage', 'feedback.intake', 'ticket.view', 'ticket.work', 'ticket.assign']],
    'department_executive' => ['scope' => 'department', 'permissions' => ['report.view', 'structure.view', 'feedback.view', 'ticket.view_assigned', 'ticket.work_assigned']],
    'response_approver' => ['scope' => 'department', 'permissions' => ['structure.view']],
    'auditor' => ['scope' => 'branch', 'permissions' => ['structure.view', 'structure.export']],
];
