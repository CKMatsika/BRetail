<?php

namespace App\Models;

class FreightLoad extends TenantRecord
{
    protected $casts = [
        'quantity' => 'decimal:2',
        'loading_date' => 'date:Y-m-d',
        'target_rate_usd' => 'decimal:2',
        'agreed_rate_usd' => 'decimal:2',
        'loaded_quantity' => 'decimal:2',
        'delivered_quantity' => 'decimal:2',
        'delivered_at' => 'datetime',
    ];
}
