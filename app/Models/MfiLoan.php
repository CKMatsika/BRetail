<?php

namespace App\Models;

class MfiLoan extends TenantRecord
{
    protected $casts = [
        'principal_amount' => 'decimal:2',
        'interest_rate_monthly' => 'decimal:3',
        'establishment_fee' => 'decimal:2',
        'insurance_fee' => 'decimal:2',
        'total_interest' => 'decimal:2',
        'total_repayable' => 'decimal:2',
        'monthly_instalment' => 'decimal:2',
        'principal_paid' => 'decimal:2',
        'interest_paid' => 'decimal:2',
        'fees_paid' => 'decimal:2',
        'penalties_charged' => 'decimal:2',
        'penalties_paid' => 'decimal:2',
        'outstanding_balance' => 'decimal:2',
        'dti_ratio_percent' => 'decimal:2',
        'application_date' => 'date:Y-m-d',
        'disbursement_date' => 'date:Y-m-d',
        'first_repayment_date' => 'date:Y-m-d',
        'maturity_date' => 'date:Y-m-d',
        'approved_at' => 'datetime',
    ];
}
