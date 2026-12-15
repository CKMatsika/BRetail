<?php

return [
    'role_permissions' => [
        'General Manager' => [
            'projects.view', 'projects.manage',
            'crm.view', 'crm.manage',
            'signatures.view', 'signatures.manage',
            'recurring.view', 'recurring.manage',
            'servicedesk.view', 'servicedesk.manage',
            'assets.view', 'assets.manage',
            'campaigns.view', 'campaigns.manage',
            'fiscalisation.view', 'fiscalisation.manage',
            'statutories.view', 'statutories.manage',
            'construction.view', 'construction.manage',
        ],
        'Branch Manager' => [
            'projects.view', 'projects.manage',
            'crm.view', 'crm.manage',
            'signatures.view', 'signatures.manage',
            'recurring.view', 'recurring.manage',
            'servicedesk.view', 'servicedesk.manage',
            'assets.view', 'assets.manage',
            'campaigns.view', 'campaigns.manage',
            'fiscalisation.view', 'fiscalisation.manage',
            'statutories.view', 'statutories.manage',
            'construction.view', 'construction.manage',
        ],
        'Accountant' => [
            'projects.view', 'projects.manage',
            'crm.view',
            'signatures.view', 'signatures.manage',
            'recurring.view', 'recurring.manage',
            'assets.view', 'assets.manage',
            'servicedesk.view',
            'fiscalisation.view', 'fiscalisation.manage',
            'statutories.view', 'statutories.manage',
            'construction.view', 'construction.manage',
        ],
        'Sales Assistant' => [
            'crm.view', 'crm.manage',
            'signatures.view', 'signatures.manage',
            'projects.view',
            'recurring.view',
            'servicedesk.view', 'servicedesk.manage',
            'campaigns.view', 'campaigns.manage',
        ],
        'Purchasing Officer' => [
            'projects.view', 'projects.manage',
            'signatures.view',
            'assets.view', 'assets.manage',
            'construction.view', 'construction.manage',
        ],
        'Auditor' => [
            'projects.view', 'crm.view', 'signatures.view', 'recurring.view',
            'servicedesk.view', 'assets.view', 'campaigns.view', 'fiscalisation.view', 'statutories.view', 'construction.view',
        ],
    ],
];
