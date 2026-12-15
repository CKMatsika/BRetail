<?php

namespace App\Models;

class VatWorkingFile extends TenantRecord
{
    protected $casts = [
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'vat_rate' => 'decimal:2',
        'standard_rated_sales' => 'decimal:2',
        'zero_rated_sales' => 'decimal:2',
        'exempt_sales' => 'decimal:2',
        'output_vat' => 'decimal:2',
        'standard_rated_purchases' => 'decimal:2',
        'import_vat' => 'decimal:2',
        'input_vat' => 'decimal:2',
        'output_adjustments' => 'decimal:2',
        'input_adjustments' => 'decimal:2',
        'net_vat_payable' => 'decimal:2',
        'transactions_snapshot' => 'array',
        'adjustments' => 'array',
        'concerns' => 'array',
        'cashflow_snapshot' => 'array',
        'submitted_at' => 'datetime',
        'paid_at' => 'datetime',
    ];
}
