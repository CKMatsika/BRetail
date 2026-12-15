<?php

namespace App\Models;

class MfiLoanProduct extends TenantRecord
{
    protected $casts = [
        'interest_rate_monthly' => 'decimal:3',
        'establishment_fee_percent' => 'decimal:2',
        'insurance_fee_percent' => 'decimal:2',
        'penalty_rate_monthly' => 'decimal:2',
        'min_amount' => 'decimal:2',
        'max_amount' => 'decimal:2',
        'max_dti_percent' => 'decimal:2',
        'requires_collateral' => 'boolean',
        'active' => 'boolean',
    ];
}
