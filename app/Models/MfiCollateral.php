<?php

namespace App\Models;

class MfiCollateral extends TenantRecord
{
    protected $casts = [
        'forced_sale_value' => 'decimal:2',
        'market_value' => 'decimal:2',
    ];
}
