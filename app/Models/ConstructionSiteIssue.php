<?php

namespace App\Models;

class ConstructionSiteIssue extends TenantRecord
{
    protected $casts = [
        'issue_date' => 'date:Y-m-d',
        'quantity' => 'decimal:4',
        'unit_cost' => 'decimal:2',
        'total_cost' => 'decimal:2',
    ];
}
