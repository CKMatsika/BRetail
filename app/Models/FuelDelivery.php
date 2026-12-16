<?php

namespace App\Models;

class FuelDelivery extends TenantRecord
{
    protected $casts = [
        'delivery_date' => 'date:Y-m-d',
        'litres_delivered' => 'decimal:2',
        'unit_cost_usd' => 'decimal:4',
        'total_cost_usd' => 'decimal:2',
    ];
}
