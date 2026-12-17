<?php

namespace App\Models;

class AmHolding extends TenantRecord
{
    protected $table = 'am_holdings';

    protected $guarded = [];

    protected $casts = [
        'is_prescribed_asset' => 'boolean',
    ];
}
