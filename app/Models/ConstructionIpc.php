<?php

namespace App\Models;

class ConstructionIpc extends TenantRecord
{
    protected $casts = [
        'valuation_date' => 'date:Y-m-d',
        'period_from' => 'date:Y-m-d',
        'period_to' => 'date:Y-m-d',
        'gross_valuation' => 'decimal:2',
        'previous_certified' => 'decimal:2',
        'this_period_gross' => 'decimal:2',
        'retention_percent' => 'decimal:2',
        'retention_amount' => 'decimal:2',
        'advance_recovery' => 'decimal:2',
        'net_before_vat' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'net_payable' => 'decimal:2',
        'line_measurements' => 'array',
    ];
}
