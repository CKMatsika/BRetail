<?php

namespace App\Models;

class FreightLoadBid extends TenantRecord
{
    protected $casts = [
        'bid_amount_usd' => 'decimal:2',
        'accepted_target_rate' => 'boolean',
    ];
}
