<?php

namespace App\Models;

class FertiliserLandedCost extends TenantRecord
{
    protected $casts = [
        'arrival_date' => 'date:Y-m-d',
        'quantity_mt' => 'decimal:3',
        'fob_cost_usd' => 'decimal:2',
        'ocean_freight_usd' => 'decimal:2',
        'port_clearing_usd' => 'decimal:2',
        'inland_haulage_usd' => 'decimal:2',
        'total_landed_usd' => 'decimal:2',
        'cost_per_mt_usd' => 'decimal:2',
        'cost_per_50kg_bag_usd' => 'decimal:2',
    ];
}
