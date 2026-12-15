<?php

namespace App\Models;

class FertiliserDispatch extends TenantRecord
{
    protected $casts = [
        'dispatch_date' => 'date:Y-m-d',
        'gross_weight_mt' => 'decimal:3',
        'tare_weight_mt' => 'decimal:3',
        'net_weight_mt' => 'decimal:3',
        'delivered_at' => 'datetime',
    ];
}
