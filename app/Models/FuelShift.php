<?php

namespace App\Models;

class FuelShift extends TenantRecord
{
    protected $casts = [
        'shift_date' => 'date:Y-m-d',
        'opening_meter' => 'decimal:2',
        'closing_meter' => 'decimal:2',
        'litres_sold' => 'decimal:2',
        'unit_price_usd' => 'decimal:4',
        'expected_sales_usd' => 'decimal:2',
        'cash_collected_usd' => 'decimal:2',
        'card_ecocash_usd' => 'decimal:2',
        'fleet_coupons_usd' => 'decimal:2',
        'variance_usd' => 'decimal:2',
    ];
}
