<?php

return [
    'role_permissions' => [
        'General Manager' => [
            'projects.view', 'projects.manage',
            'crm.view', 'crm.manage',
            'signatures.view', 'signatures.manage',
            'recurring.view', 'recurring.manage',
        ],
        'Branch Manager' => [
            'projects.view', 'projects.manage',
            'crm.view', 'crm.manage',
            'signatures.view', 'signatures.manage',
            'recurring.view', 'recurring.manage',
        ],
        'Accountant' => [
            'projects.view', 'projects.manage',
            'crm.view',
            'signatures.view', 'signatures.manage',
            'recurring.view', 'recurring.manage',
        ],
        'Sales Assistant' => [
            'crm.view', 'crm.manage',
            'signatures.view', 'signatures.manage',
            'projects.view',
            'recurring.view',
        ],
        'Purchasing Officer' => [
            'projects.view', 'projects.manage',
            'signatures.view',
        ],
        'Auditor' => [
            'projects.view', 'crm.view', 'signatures.view', 'recurring.view',
        ],
    ],
];
