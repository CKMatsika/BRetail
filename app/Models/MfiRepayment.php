<?php

namespace App\Models;

class MfiRepayment extends TenantRecord
{
    protected $casts = [
        'payment_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'allocated_penalty' => 'decimal:2',
        'allocated_interest' => 'decimal:2',
        'allocated_fees' => 'decimal:2',
        'allocated_principal' => 'decimal:2',
    ];
}
