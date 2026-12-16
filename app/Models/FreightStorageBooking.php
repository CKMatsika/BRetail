<?php

namespace App\Models;

class FreightStorageBooking extends TenantRecord
{
    protected $casts = [
        'quantity' => 'decimal:2',
        'check_in_date' => 'date:Y-m-d',
        'check_out_date' => 'date:Y-m-d',
        'rate_per_unit_day_usd' => 'decimal:4',
        'total_charge_usd' => 'decimal:2',
    ];
}
