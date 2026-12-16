<?php

namespace App\Models;

class FuelTankDip extends TenantRecord
{
    protected $casts = [
        'dip_date' => 'date:Y-m-d',
        'book_litres' => 'decimal:2',
        'physical_dip_litres' => 'decimal:2',
        'variance_litres' => 'decimal:2',
        'variance_percent' => 'decimal:3',
        'alert_triggered' => 'boolean',
    ];
}
