<?php

return [
    'role_permissions' => [
        'General Manager' => ['documents.view', 'documents.upload', 'documents.process'],
        'Accountant' => ['documents.view', 'documents.upload', 'documents.process'],
        'Purchasing Officer' => ['documents.view', 'documents.upload', 'documents.process'],
        'Branch Manager' => ['documents.view', 'documents.upload', 'documents.process'],
        'Sales Assistant' => ['documents.view', 'documents.upload'],
        'Auditor' => ['documents.view'],
    ],
    'types' => [
        'supplier_invoice' => [
            'label' => 'Supplier Invoice / Bill',
            'target_module' => 'purchasing',
            'description' => 'Posts into Purchasing as a Direct Supplier Bill',
        ],
        'expense_receipt' => [
            'label' => 'Expense Receipt',
            'target_module' => 'accounting',
            'description' => 'Posts into Accounting Cashbook as a payment',
        ],
        'tender_rfp' => [
            'label' => 'Tender / RFQ / RFP',
            'target_module' => 'tenders',
            'description' => 'Creates a Tender opportunity and attaches the RFP',
        ],
        'compliance_certificate' => [
            'label' => 'Compliance Certificate',
            'target_module' => 'compliance',
            'description' => 'Registers certificate in Compliance Documents with expiry tracking',
        ],
        'general' => [
            'label' => 'General / Archive Document',
            'target_module' => 'documents',
            'description' => 'Archives in the searchable Document Vault',
        ],
    ],
];
