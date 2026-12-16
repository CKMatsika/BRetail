<?php

namespace App\Models;

class FuelTank extends TenantRecord
{
    protected $casts = [
        'capacity_litres' => 'decimal:2',
        'current_book_litres' => 'decimal:2',
        'pump_price_usd' => 'decimal:4',
        'cost_per_litre_usd' => 'decimal:4',
        'active' => 'boolean',
    ];
}
