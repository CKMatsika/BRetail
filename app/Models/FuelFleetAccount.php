<?php

namespace App\Models;

class FuelFleetAccount extends TenantRecord
{
    protected $casts = [
        'credit_limit_usd' => 'decimal:2',
        'current_balance_usd' => 'decimal:2',
    ];
}
