<?php

namespace App\Models;

class TobaccoInputIssue extends TenantRecord
{
    protected $casts = [
        'issue_date' => 'date:Y-m-d',
        'quantity' => 'decimal:2',
        'unit_cost_usd' => 'decimal:2',
        'total_cost_usd' => 'decimal:2',
    ];
}
