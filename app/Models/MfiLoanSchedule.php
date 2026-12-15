<?php

namespace App\Models;

class MfiLoanSchedule extends TenantRecord
{
    protected $casts = [
        'due_date' => 'date:Y-m-d',
        'paid_date' => 'date:Y-m-d',
        'principal_due' => 'decimal:2',
        'interest_due' => 'decimal:2',
        'fees_due' => 'decimal:2',
        'total_due' => 'decimal:2',
        'principal_paid' => 'decimal:2',
        'interest_paid' => 'decimal:2',
        'fees_paid' => 'decimal:2',
        'penalty_paid' => 'decimal:2',
    ];
}
