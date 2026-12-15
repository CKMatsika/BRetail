<?php

namespace App\Models;

class CorporateContract extends TenantRecord
{
    protected $casts = [
        'contract_value' => 'decimal:2',
        'start_date' => 'date:Y-m-d',
        'expiry_date' => 'date:Y-m-d',
        'notice_days' => 'integer',
        'auto_renews' => 'boolean',
    ];
}
