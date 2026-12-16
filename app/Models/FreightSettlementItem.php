<?php

namespace App\Models;

class FreightSettlementItem extends TenantRecord
{
    protected $casts = [
        'entry_date' => 'date:Y-m-d',
        'amount_usd' => 'decimal:2',
        'fuel_litres' => 'decimal:2',
    ];
}
