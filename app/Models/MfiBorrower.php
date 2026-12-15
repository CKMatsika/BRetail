<?php

namespace App\Models;

class MfiBorrower extends TenantRecord
{
    protected $casts = [
        'monthly_net_income' => 'decimal:2',
        'is_pep' => 'boolean',
    ];
}
