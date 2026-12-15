<?php

namespace App\Models;

class StatutoryFiling extends TenantRecord
{
    protected $casts = [
        'tax_year' => 'integer',
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'base_amount' => 'decimal:2',
        'rate_percent' => 'decimal:4',
        'qpd_percentage' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'levy_amount' => 'decimal:2',
        'penalties_interest' => 'decimal:2',
        'total_payable' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'calculation_breakdown' => 'array',
        'submitted_at' => 'datetime',
        'paid_at' => 'datetime',
    ];
}
